<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Tests\Functional\Handover;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Console\Tester\CommandTester;
use Webconsulting\WebconNewsletter\Configuration\SecretResolver;
use Webconsulting\WebconNewsletter\Contract\AccountDirectoryInterface;
use Webconsulting\WebconNewsletter\Contract\TransportFactoryInterface;
use Webconsulting\WebconNewsletter\Domain\Dto\DoubleOptInRequest;
use Webconsulting\WebconNewsletter\Domain\Enum\IssueState;
use Webconsulting\WebconNewsletter\Domain\Enum\LogAction;
use Webconsulting\WebconNewsletter\Domain\Enum\TransportReason;
use Webconsulting\WebconNewsletter\Domain\Repository\IssueRepository;
use Webconsulting\WebconNewsletter\Task\CleanDryRunCommand;
use Webconsulting\WebconNewsletter\Task\SyncStatusCommand;
use Webconsulting\WebconNewsletter\Transport\DryRunTransport;
use Webconsulting\WebconNewsletter\Transport\TransportFactory;

/** The default transport. ScriptedRequestFactory has no answers here: a request would fail the test. */
final class DryRunTest extends HandoverTestCase
{
    /**
     * @return iterable<string, array{string, bool, bool, TransportReason}>
     */
    public static function settings(): iterable
    {
        yield 'default' => ['dryrun', false, false, TransportReason::Configured];
        yield 'a key alone' => ['dryrun', true, false, TransportReason::Configured];
        yield 'Brevo without a key' => ['brevo', false, false, TransportReason::KeyMissing];
        yield 'Brevo with a key' => ['brevo', true, false, TransportReason::Live];
        yield 'locked: default' => ['dryrun', false, true, TransportReason::Locked];
        yield 'locked: a key alone' => ['dryrun', true, true, TransportReason::Locked];
        yield 'locked: Brevo without a key' => ['brevo', false, true, TransportReason::Locked];
        yield 'locked: Brevo with a key' => ['brevo', true, true, TransportReason::Locked];
    }

    #[Test]
    #[DataProvider('settings')]
    public function theLockWinsOverEverySetting(string $transport, bool $key, bool $lock, TransportReason $reason): void
    {
        $this->writeSite(['newsletter' => ['transport' => $transport]]);
        putenv(SecretResolver::BREVO_ENVIRONMENT . ($key ? '=' . self::KEY : ''));
        putenv(TransportFactory::LOCK . ($lock ? '=1' : ''));
        try {
            $factory = $this->get(TransportFactoryInterface::class);
            self::assertSame($reason, $factory->decide($this->site())->reason);
            self::assertSame($reason === TransportReason::Live, $factory->forSite($this->site())->isLive());
            self::assertSame($reason !== TransportReason::Live, $factory->forSite($this->site()) instanceof DryRunTransport);
        } finally {
            putenv(TransportFactory::LOCK);
        }
    }

    #[Test]
    public function aWholeIssueGoesThroughWithoutARequest(): void
    {
        $service = $this->service();
        $issue = $this->createIssue(['send_at' => new \DateTimeImmutable('+1 day'), 'list_ids' => [1, 3]]);
        self::assertTrue($service->sendTest($issue, ['ada@example.org'], 1)->dryRun);
        $issue = $service->handOver($service->approve($this->read($issue), 1), 1);
        self::assertSame(DryRunTransport::FIRST_CAMPAIGN_ID + $issue->uid, $issue->brevoCampaignId);
        self::assertNull($service->campaignUrl($issue));
        $issue = $service->schedule($service->cancelSchedule($service->schedule($issue, 1), 1), 1);
        self::assertSame(IssueState::Scheduled, $service->synchronise($issue)->state);

        $this->getConnectionPool()->getConnectionForTable('tx_webconnewsletter_issue')->update('tx_webconnewsletter_issue', ['send_at' => time() - 60], ['uid' => $issue->uid]);
        $tester = new CommandTester($this->get(SyncStatusCommand::class));
        self::assertSame(0, $tester->execute([]));
        $sent = $this->read($issue);
        self::assertSame(IssueState::Sent, $sent->state);
        self::assertSame(128, $sent->statistics['delivered']);
        self::assertContains(LogAction::DryRun, $this->timeline($issue));
        self::assertSame([], $this->http()->calls());
    }

    #[Test]
    public function aCampaignOfTheDryRunIsNotTakenToBrevo(): void
    {
        $service = $this->service();
        $issue = $service->handOver($this->approvedIssue(), 1);
        $this->connectBrevo();
        $this->http()->answer(201, ['id' => 77]);

        try {
            $service->schedule($issue, 1);
            self::fail('An exception was expected.');
        } catch (\Webconsulting\WebconNewsletter\Domain\Exception\HandoverRefusedException $exception) {
            self::assertSame('webcon_newsletter.handover:refused.transportChanged', $exception->label());
        }
        self::assertSame(77, $service->handOver($this->read($issue), 1)->brevoCampaignId);
        self::assertSame(['POST /v3/emailCampaigns'], $this->http()->calls());
    }

    #[Test]
    public function theFiveCallsOfTheSignUpExistHereToo(): void
    {
        $transport = $this->get(TransportFactoryInterface::class)->forSite($this->site());
        $transport->requestDoubleOptIn(new DoubleOptInRequest('ada@example.org', [1], 1, 'https://example.org/'));
        $transport->removeFromLists('ada@example.org', [1]);
        self::assertNull($transport->contact('ada@example.org'));
        self::assertCount(1, $transport->folders());
        self::assertSame(4, $transport->createList('Website', 1)->id);

        $lists = $this->get(AccountDirectoryInterface::class)->lists($this->site());
        self::assertSame([1, 2, 3, 4], array_column($lists->value ?? [], 'id'));
        self::assertSame([], $this->http()->calls());
    }

    #[Test]
    public function oldIssuesOfTheDryRunAreRemovedAndNothingElse(): void
    {
        $service = $this->service();
        $old = $service->handOver($this->approvedIssue(), 1);
        $fresh = $service->handOver($service->approve($this->createIssue(['title' => 'Fresh']), 1), 1);
        $live = $this->createIssue(['title' => 'Live']);
        $connection = $this->getConnectionPool()->getConnectionForTable('tx_webconnewsletter_issue');
        $connection->update('tx_webconnewsletter_issue', ['tstamp' => time() - 40 * 86400], ['uid' => $old->uid]);
        $connection->update('tx_webconnewsletter_issue', ['tstamp' => time() - 40 * 86400, 'transport' => 'brevo'], ['uid' => $live->uid]);
        $tester = new CommandTester($this->get(CleanDryRunCommand::class));

        $tester->execute([]);
        self::assertCount(3, $this->get(IssueRepository::class)->findBySite('test'));
        $tester->execute(['--execute' => true]);

        self::assertEqualsCanonicalizing([$fresh->uid, $live->uid], array_column($this->get(IssueRepository::class)->findBySite('test'), 'uid'));
        self::assertSame([], $this->timeline($old));
    }
}
