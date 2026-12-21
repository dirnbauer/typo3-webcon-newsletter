<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Tests\Functional\Handover;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Webconsulting\WebconNewsletter\Configuration\SecretResolver;
use Webconsulting\WebconNewsletter\Domain\Enum\IssueState;
use Webconsulting\WebconNewsletter\Domain\Enum\LogAction;
use Webconsulting\WebconNewsletter\Domain\Enum\PreflightStage;
use Webconsulting\WebconNewsletter\Domain\Enum\TransportErrorKind;
use Webconsulting\WebconNewsletter\Domain\Enum\TransportName;
use Webconsulting\WebconNewsletter\Domain\Exception\HandoverRefusedException;
use Webconsulting\WebconNewsletter\Domain\Exception\TransportException;
use Webconsulting\WebconNewsletter\Domain\IssueStateMachine;
use Webconsulting\WebconNewsletter\Domain\Model\Issue;
use Webconsulting\WebconNewsletter\Domain\Repository\IssueRepository;
use Webconsulting\WebconNewsletter\Support\Cast;

/** The hand-over with Brevo as transport and answers from a list. */
final class HandoverServiceTest extends HandoverTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->connectBrevo();
    }

    #[Test]
    public function anApprovalStoresTheSnapshot(): void
    {
        $issue = $this->approvedIssue();

        self::assertSame(IssueState::Approved, $issue->state);
        self::assertStringContainsString('News in January', $issue->htmlSnapshot);
        self::assertSame(hash('sha256', $issue->htmlSnapshot), $issue->contentHash);
        self::assertSame(strlen($issue->htmlSnapshot), $issue->htmlBytes);
        self::assertSame(1, $issue->approvedBy);
        self::assertSame([PreflightStage::Checks], $this->checks()->stages);
        self::assertSame([], $this->http()->calls());
    }

    #[Test]
    public function fourEyesNeedASecondPerson(): void
    {
        $this->writeSite(['newsletter' => ['approval' => ['fourEyes' => true]]]);
        $issue = $this->createIssue(user: 2);

        self::assertSame('webcon_newsletter.handover:refused.fourEyes', $this->service()->approvalProblem($issue, 2));
        self::assertNull($this->service()->approvalProblem($issue, 1));
        self::assertSame(IssueState::Approved, $this->service()->approve($issue, 1)->state);
    }

    #[Test]
    public function aBlockingCheckStopsEveryStep(): void
    {
        $approved = $this->approvedIssue();
        $this->checks()->blocks = true;
        foreach ([fn(): Issue => $this->service()->approve($this->createIssue(['title' => 'Two']), 1), fn(): Issue => $this->service()->handOver($approved, 1)] as $step) {
            try {
                $step();
                self::fail('An exception was expected.');
            } catch (HandoverRefusedException $exception) {
                self::assertTrue($exception->report?->isBlocked());
            }
        }
        self::assertSame([], $this->http()->calls());
        self::assertSame(IssueState::Approved, $this->read($approved)->state);
    }

    #[Test]
    public function fromTheHandOverToTheStatistics(): void
    {
        $approved = $this->approvedIssue();
        $this->http()->answer(201, ['id' => 77])
            ->answer(204)
            ->answer(200, ['status' => 'queued'])
            ->answer(200, ['status' => 'sent', 'sentDate' => '2027-01-15T09:00:05+01:00', 'statistics' => ['globalStats' => ['delivered' => 5]]])
            ->answer(200, ['status' => 'sent', 'statistics' => ['globalStats' => ['delivered' => 6]]]);

        $handedOver = $this->service()->handOver($approved, 1);
        self::assertSame([IssueState::HandedOver, 77, TransportName::Brevo, ''], [$handedOver->state, $handedOver->brevoCampaignId, $handedOver->transport, $handedOver->lastError]);
        $body = Cast::map($this->http()->requests[0]['body'] ?? null);
        self::assertSame($approved->htmlSnapshot, $body['htmlContent']);
        self::assertSame($handedOver->handoverUuid, $body['tag']);
        self::assertSame('Newsletter January 2027 (2027-01-15)', $body['name']);
        self::assertSame('https://app.brevo.com/', $this->service()->campaignUrl($handedOver));

        $scheduled = $this->service()->schedule($handedOver, 1);
        self::assertSame(IssueState::Scheduled, $scheduled->state);
        self::assertSame(IssueState::Scheduled, $this->service()->synchronise($scheduled)->state);
        $sent = $this->service()->synchronise($scheduled);
        self::assertSame(IssueState::Sent, $sent->state);
        self::assertSame(5, $sent->statistics['delivered']);
        self::assertSame((new \DateTimeImmutable('2027-01-15T09:00:05+01:00'))->getTimestamp(), $sent->sentAt?->getTimestamp());
        self::assertSame(6, $this->service()->synchronise($sent)->statistics['delivered']);

        self::assertSame(['POST /v3/emailCampaigns', 'PUT /v3/emailCampaigns/77', 'GET /v3/emailCampaigns/77', 'GET /v3/emailCampaigns/77', 'GET /v3/emailCampaigns/77'], $this->http()->calls());
        self::assertSame([LogAction::Created, LogAction::Approved, LogAction::StateChanged, LogAction::HandedOver, LogAction::Scheduled, LogAction::Sent], $this->timeline($sent));
        $this->assertNoKeyStored();
    }

    #[Test]
    public function aSecondHandOverUpdatesTheSameCampaign(): void
    {
        $this->http()->answer(201, ['id' => 77])->answer(204);
        $issue = $this->service()->handOver($this->approvedIssue(), 1);

        $draft = $this->get(IssueRepository::class)->update($issue, ['subject' => 'Corrected'], 1);
        self::assertSame(IssueState::Draft, $draft->state);
        $again = $this->service()->handOver($this->service()->approve($draft, 1), 1);

        self::assertSame(77, $again->brevoCampaignId);
        self::assertSame(['POST /v3/emailCampaigns', 'PUT /v3/emailCampaigns/77'], $this->http()->calls());
        self::assertSame('Corrected', Cast::map($this->http()->requests[1]['body'] ?? null)['subject']);
    }

    #[Test]
    public function aTimeOutOnCreateIsResolvedBothWays(): void
    {
        $this->http()->failWith('timed out')
            ->answer(200, ['campaigns' => []])
            ->answer(200, ['campaigns' => []])
            ->answer(504);
        $issue = $this->approvedIssue();

        $unknown = $this->failing(fn(): Issue => $this->service()->handOver($issue, 1), TransportErrorKind::Timeout, $issue);
        self::assertSame(IssueState::Unknown, $unknown->state);
        $approved = $this->service()->lookUp($unknown, 1);
        self::assertSame(IssueState::Approved, $approved->state);
        self::assertSame($unknown->handoverUuid, $approved->handoverUuid);

        // The next hand-over looks once more before it creates.
        $unknown = $this->failing(fn(): Issue => $this->service()->handOver($approved, 1), TransportErrorKind::ServerError, $issue);
        self::assertSame(IssueState::Unknown, $unknown->state);
        $this->http()->answer(200, ['campaigns' => [['id' => 78, 'tag' => $unknown->handoverUuid]]]);
        $found = $this->service()->lookUp($unknown, 1);

        self::assertSame(IssueState::HandedOver, $found->state);
        self::assertSame(78, $found->brevoCampaignId);
        self::assertSame(['POST /v3/emailCampaigns', 'GET /v3/emailCampaigns', 'GET /v3/emailCampaigns', 'POST /v3/emailCampaigns', 'GET /v3/emailCampaigns'], $this->http()->calls());
    }

    /**
     * @return iterable<string, array{int, array<string, string>, TransportErrorKind, IssueState}>
     */
    public static function refusals(): iterable
    {
        yield '400' => [400, ['code' => 'invalid_parameter', 'message' => 'sender is invalid'], TransportErrorKind::InvalidRequest, IssueState::Failed];
        yield '401' => [401, ['code' => 'unauthorized'], TransportErrorKind::KeyRefused, IssueState::Approved];
        yield '402' => [402, ['code' => 'not_enough_credits'], TransportErrorKind::NoCredits, IssueState::Failed];
        yield '405' => [405, [], TransportErrorKind::NotInPlan, IssueState::Approved];
        yield '429' => [429, [], TransportErrorKind::RateLimited, IssueState::Approved];
    }

    /**
     * @param array<string, string> $body
     */
    #[Test]
    #[DataProvider('refusals')]
    public function aRefusalLeavesTheIssueWhereThePlanSays(int $status, array $body, TransportErrorKind $kind, IssueState $state): void
    {
        $issue = $this->approvedIssue();
        $this->http()->answer($status, $body, ['x-sib-ratelimit-reset' => '90']);

        $after = $this->failing(fn(): Issue => $this->service()->handOver($issue, 1), $kind, $issue);

        self::assertSame($state, $after->state);
        self::assertSame('', $after->handoverUuid, 'nothing was created, so there is nothing to look for');
        self::assertSame($kind, TransportException::fromLog(Cast::map(json_decode($after->lastError, true)))?->kind);
        self::assertSame(LogAction::Error, $this->timeline($after)[3]);
        self::assertCount(1, $this->http()->requests);
        $this->assertNoKeyStored();
    }

    #[Test]
    public function aCampaignThatIsGoneIsCreatedAgain(): void
    {
        $this->http()->answer(201, ['id' => 77])->answer(404)->answer(201, ['id' => 90]);
        $issue = $this->service()->handOver($this->approvedIssue(), 1);

        $approved = $this->failing(fn(): Issue => $this->service()->schedule($issue, 1), TransportErrorKind::NotFound, $issue);

        self::assertSame([IssueState::Approved, 0], [$approved->state, $approved->brevoCampaignId]);
        self::assertSame(90, $this->service()->handOver($approved, 1)->brevoCampaignId);
    }

    #[Test]
    public function aScheduleNeedsADateFarEnoughAhead(): void
    {
        $this->http()->answer(201, ['id' => 77]);
        $issue = $this->service()->handOver($this->approvedIssue(), 1);
        $issues = $this->get(IssueRepository::class);

        $issue = $issues->update($issue, ['send_at' => 0], 1);
        $this->refused(fn(): Issue => $this->service()->schedule($issue, 1), 'refused.noSendDate');
        $issue = $issues->update($issue, ['send_at' => new \DateTimeImmutable('+14 minutes')], 1);
        self::assertSame(IssueState::HandedOver, $issue->state, 'a new send date alone keeps the hand-over');
        $this->refused(fn(): Issue => $this->service()->schedule($issue, 1), 'refused.tooSoon');
        $this->refused(fn(): Issue => $this->service()->schedule($this->createIssue(['title' => 'Other']), 1), 'refused.notHandedOver');
        self::assertCount(1, $this->http()->requests);
    }

    #[Test]
    public function aScheduleWhoseAnswerGotLostIsLookedUp(): void
    {
        $this->http()->answer(201, ['id' => 77])->failWith('timed out')->answer(200, ['status' => 'queued']);
        $issue = $this->service()->handOver($this->approvedIssue(), 1);

        self::assertSame(IssueState::Scheduled, $this->service()->schedule($issue, 1)->state);
    }

    #[Test]
    public function aScheduleThatFailedKeepsTheCampaign(): void
    {
        $this->http()->answer(201, ['id' => 77])->answer(500)->answer(500)->answer(200, ['status' => 'queued']);
        $issue = $this->service()->handOver($this->approvedIssue(), 1);

        $after = $this->failing(fn(): Issue => $this->service()->schedule($issue, 1), TransportErrorKind::ServerError, $issue);
        self::assertSame(IssueState::HandedOver, $after->state);
        self::assertSame(IssueState::Scheduled, $this->service()->synchronise($after)->state, 'Brevo had taken it after all');
    }

    #[Test]
    public function cancellingStaysScheduledUntilBrevoConfirms(): void
    {
        $this->http()->answer(201, ['id' => 77])->answer(204)->answer(500)->answer(204);
        $issue = $this->service()->schedule($this->service()->handOver($this->approvedIssue(), 1), 1);

        $after = $this->failing(fn(): Issue => $this->service()->cancelSchedule($issue, 1), TransportErrorKind::ServerError, $issue);
        self::assertSame(IssueState::Scheduled, $after->state);
        $cancelled = $this->service()->cancelSchedule($after, 1);
        self::assertSame(IssueState::HandedOver, $cancelled->state);
        self::assertSame(['status' => 'suspended'], $this->http()->requests[3]['body'] ?? null);
    }

    #[Test]
    public function reschedulingASuspendedCampaignKeepsItsIdAndAudience(): void
    {
        $this->http()->answer(201, ['id' => 77])->answer(204)->answer(204)->answer(204)
            ->answer(200, ['status' => 'sent', 'statistics' => ['globalStats' => ['delivered' => 1]]]);
        $service = $this->service();
        $scheduled = $service->schedule($service->handOver($this->approvedIssue(), 1), 1);
        $paused = $service->cancelSchedule($scheduled, 1);
        $newTime = new \DateTimeImmutable('+2 days');
        $changed = $this->get(IssueRepository::class)->update($paused, ['send_at' => $newTime], 1);
        $rescheduled = $service->schedule($changed, 1);

        self::assertSame(IssueState::Scheduled, $rescheduled->state);
        self::assertSame(77, $rescheduled->brevoCampaignId);
        self::assertSame(['status' => 'suspended'], $this->http()->requests[2]['body'] ?? null);
        self::assertSame(['listIds' => $scheduled->listIds], $this->http()->requests[3]['body']['recipients'] ?? null);
        self::assertSame($newTime->getTimestamp(), $rescheduled->sendAt?->getTimestamp());
        $sent = $service->synchronise($rescheduled);
        self::assertSame(IssueState::Sent, $sent->state);
        self::assertSame(1, $sent->statistics['delivered'] ?? null);
        self::assertSame([
            'POST /v3/emailCampaigns', 'PUT /v3/emailCampaigns/77', 'PUT /v3/emailCampaigns/77/status',
            'PUT /v3/emailCampaigns/77', 'GET /v3/emailCampaigns/77',
        ], $this->http()->calls());
    }

    #[Test]
    public function aCampaignCancelledInBrevoIsNoLongerScheduled(): void
    {
        $this->http()->answer(201, ['id' => 77])->answer(204)->answer(200, ['status' => 'suspended']);
        $issue = $this->service()->schedule($this->service()->handOver($this->approvedIssue(), 1), 1);

        self::assertSame(IssueState::HandedOver, $this->service()->synchronise($issue)->state);
    }

    #[Test]
    public function aTestMailCreatesTheCampaignThatIsHandedOverLater(): void
    {
        $this->http()->answer(201, ['id' => 77])->answer(204)
            ->answer(204)->answer(400, ['code' => 'invalid_parameter', 'data' => ['unexistingEmails' => ['nobody@example.org']]])
            ->answer(204);
        $issue = $this->createIssue(['send_at' => new \DateTimeImmutable('+1 day')]);

        $result = $this->service()->sendTest($issue, ['ada@example.org', 'ada@example.org '], 1);
        $tested = $this->read($issue);
        self::assertSame(['ada@example.org'], $result->sent);
        self::assertTrue($tested->isTested());
        self::assertSame([IssueState::Draft, 77], [$tested->state, $tested->brevoCampaignId]);
        self::assertSame(['nobody@example.org'], $this->service()->sendTest($tested, ['nobody@example.org'], 1)->unknown);
        $this->service()->handOver($this->service()->approve($tested, 1), 1);

        self::assertSame(['POST /v3/emailCampaigns', 'POST /v3/emailCampaigns/77/sendTest', 'PUT /v3/emailCampaigns/77', 'POST /v3/emailCampaigns/77/sendTest', 'PUT /v3/emailCampaigns/77'], $this->http()->calls());
        $log = serialize($this->getConnectionPool()->getConnectionForTable('tx_webconnewsletter_log')->select(['*'], 'tx_webconnewsletter_log')->fetchAllAssociative());
        self::assertStringNotContainsString('@', $log, 'no addresses in the log');
    }

    #[Test]
    public function aTestMailNeedsOneToFiveAddresses(): void
    {
        $issue = $this->createIssue();
        foreach ([[], ['no address'], array_map(static fn(int $i): string => 'a' . $i . '@example.org', range(1, 6))] as $addresses) {
            $this->refused(fn(): mixed => $this->service()->sendTest($issue, $addresses, 1), 'refused.testAddresses');
        }
        self::assertSame([], $this->http()->calls());
    }

    #[Test]
    public function withoutAKeyNothingPretendsToBeAHandOver(): void
    {
        $issue = $this->approvedIssue();
        putenv(SecretResolver::BREVO_ENVIRONMENT);

        $this->refused(fn(): Issue => $this->service()->handOver($issue, 1), 'refused.keyMissing');
        self::assertSame(IssueState::Approved, $this->read($issue)->state);
    }

    #[Test]
    public function aRequestThatDiedCanBeLookedUpAfterTwoMinutes(): void
    {
        $issue = $this->get(IssueStateMachine::class)->transition($this->approvedIssue(), IssueState::HandingOver, 1, ['transport' => 'brevo', 'handover_uuid' => 'tag']);
        $this->refused(fn(): Issue => $this->service()->handOver($issue, 1), 'refused.notApproved');
        $this->refused(fn(): Issue => $this->service()->lookUp($issue, 1), 'refused.stillRunning');
        $this->getConnectionPool()->getConnectionForTable('tx_webconnewsletter_issue')->update('tx_webconnewsletter_issue', ['tstamp' => time() - 121], ['uid' => $issue->uid]);
        $this->http()->answer(200, ['campaigns' => [['id' => 5, 'tag' => 'tag']]]);

        self::assertSame(5, $this->service()->lookUp($issue, 1)->brevoCampaignId);
    }

    /** Runs a step that Brevo refuses and returns the issue as it is afterwards. */
    private function failing(\Closure $step, TransportErrorKind $kind, Issue $issue): Issue
    {
        try {
            $step();
        } catch (TransportException $exception) {
            self::assertSame($kind, $exception->kind);

            return $this->read($issue);
        }
        self::fail('A TransportException was expected.');
    }

    private function refused(\Closure $step, string $label): void
    {
        try {
            $step();
        } catch (HandoverRefusedException $exception) {
            self::assertSame('webcon_newsletter.handover:' . $label, $exception->label());

            return;
        }
        self::fail('A HandoverRefusedException was expected.');
    }
}
