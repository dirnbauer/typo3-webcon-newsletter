<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Handover;

use Psr\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\DependencyInjection\Attribute\AsAlias;
use Symfony\Component\Uid\Uuid;
use TYPO3\CMS\Core\Locking\Exception\LockAcquireWouldBlockException;
use TYPO3\CMS\Core\Locking\LockFactory;
use TYPO3\CMS\Core\Locking\LockingStrategyInterface;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Site\SiteFinder;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use Webconsulting\WebconNewsletter\Configuration\MasterDataFactory;
use Webconsulting\WebconNewsletter\Contract\EmailRendererInterface;
use Webconsulting\WebconNewsletter\Contract\HandoverServiceInterface;
use Webconsulting\WebconNewsletter\Contract\NewsletterTransportInterface;
use Webconsulting\WebconNewsletter\Contract\PreflightRunnerInterface;
use Webconsulting\WebconNewsletter\Contract\TransportFactoryInterface;
use Webconsulting\WebconNewsletter\Domain\Dto\CampaignReference;
use Webconsulting\WebconNewsletter\Domain\Dto\CampaignStatus;
use Webconsulting\WebconNewsletter\Domain\Dto\TestResult;
use Webconsulting\WebconNewsletter\Domain\Enum\CampaignState;
use Webconsulting\WebconNewsletter\Domain\Enum\IssueState;
use Webconsulting\WebconNewsletter\Domain\Enum\LogAction;
use Webconsulting\WebconNewsletter\Domain\Enum\PreflightStage;
use Webconsulting\WebconNewsletter\Domain\Enum\TransportErrorKind;
use Webconsulting\WebconNewsletter\Domain\Enum\TransportName;
use Webconsulting\WebconNewsletter\Domain\Enum\TransportReason;
use Webconsulting\WebconNewsletter\Domain\Exception\HandoverRefusedException;
use Webconsulting\WebconNewsletter\Domain\Exception\TransportException;
use Webconsulting\WebconNewsletter\Domain\IssueStateMachine;
use Webconsulting\WebconNewsletter\Domain\Model\Issue;
use Webconsulting\WebconNewsletter\Email\EmailDocumentFactory;
use Webconsulting\WebconNewsletter\Event\AfterHandoverEvent;
use Webconsulting\WebconNewsletter\Event\BeforeHandoverEvent;

/**
 * Approval, hand-over and schedule. Three rules keep a campaign from existing twice:
 *
 * 1. The tag ("handover_uuid") is stored before the first call. A campaign whose answer got lost is
 *    looked up by it before anything is created.
 * 2. An issue with a campaign id only ever updates that campaign.
 * 3. The state "handing_over" is taken in the database by one request; a second one finds it gone.
 */
#[AsAlias(HandoverServiceInterface::class)]
readonly class HandoverService implements HandoverServiceInterface
{
    private const int MAX_TEST_ADDRESSES = 5;
    /** Longer than any call to Brevo takes: after that, "handing_over" is a request that died. */
    private const int CALL_IS_OVER = 120;
    private const string CREATE = 'createCampaign';
    private const string LABEL = 'webcon_newsletter.handover:';

    public function __construct(
        private SiteFinder $siteFinder,
        private MasterDataFactory $masterDataFactory,
        private TransportFactoryInterface $transportFactory,
        private PreflightRunnerInterface $preflight,
        private EmailDocumentFactory $documentFactory,
        private EmailRendererInterface $renderer,
        private CampaignPayloadFactory $payloadFactory,
        private IssueStateMachine $stateMachine,
        private EventDispatcherInterface $eventDispatcher,
        private LockFactory $lockFactory,
    ) {}

    public function approvalProblem(Issue $issue, int $user): ?string
    {
        if ($issue->state !== IssueState::Draft) {
            return self::LABEL . 'refused.notDraft';
        }

        return $issue->editedBy === $user && $this->masterDataFactory->forSite($this->site($issue))->fourEyes
            ? self::LABEL . 'refused.fourEyes'
            : null;
    }

    public function approve(Issue $issue, int $user): Issue
    {
        $issue = $this->stateMachine->get($issue->uid);
        $problem = $this->approvalProblem($issue, $user);
        if ($problem !== null) {
            throw new HandoverRefusedException('Issue ' . $issue->uid . ' cannot be approved by user ' . $user, $problem);
        }
        $this->runChecks($issue, PreflightStage::Checks);
        $email = $this->renderer->render($this->documentFactory->forIssue($issue));

        return $this->stateMachine->transition($issue, IssueState::Approved, $user, [
            'html_snapshot' => $email->html,
            'text_snapshot' => $email->text,
            'content_hash' => $email->hash(),
            'html_bytes' => $email->bytes(),
            'approved_by' => $user,
            'approved_at' => time(),
            'last_error' => '',
        ], LogAction::Approved, ['hash' => $email->hash(), 'bytes' => $email->bytes()]);
    }

    public function sendTest(Issue $issue, array $addresses, int $user): TestResult
    {
        return $this->alone($issue, fn(): TestResult => $this->doSendTest($issue, $addresses, $user));
    }

    /**
     * @param list<string> $addresses
     */
    private function doSendTest(Issue $issue, array $addresses, int $user): TestResult
    {
        $issue = $this->stateMachine->get($issue->uid);
        if (!in_array($issue->state, [IssueState::Draft, IssueState::Approved, IssueState::HandedOver], true)) {
            throw $this->refused($issue, 'refused.state');
        }
        $addresses = array_values(array_unique(array_map(trim(...), $addresses)));
        $valid = array_filter($addresses, GeneralUtility::validEmail(...));
        if ($addresses === [] || count($addresses) > self::MAX_TEST_ADDRESSES || count($valid) !== count($addresses)) {
            throw $this->refused($issue, 'refused.testAddresses');
        }
        if ($issue->subject === '' || $issue->senderId === 0) {
            throw $this->refused($issue, 'refused.testIncomplete');
        }
        $transport = $this->currentTransport($issue);
        $mayExist = self::mayExist($issue, $transport);
        $issue = $this->prepare($issue, $transport);
        try {
            $reference = $this->createOrUpdate($issue, $transport, $mayExist);
            $issue = $this->stateMachine->record($issue, ['brevo_campaign_id' => $reference->id]);
            $result = $transport->sendTest($reference, $addresses);
        } catch (TransportException $exception) {
            $isGone = $exception->kind === TransportErrorKind::NotFound && $issue->state === IssueState::HandedOver;
            $this->failed($issue, $exception, $user, $isGone ? IssueState::Approved : $issue->state);
            throw $exception;
        }
        $detail = ['sent' => count($result->sent), 'blocked' => count($result->blocked), 'unknown' => count($result->unknown), 'withoutList' => count($result->withoutList), 'dryRun' => $result->dryRun];
        $this->stateMachine->record($issue, $result->sent === [] ? ['last_error' => ''] : ['last_error' => '', 'test_sent_at' => time()], LogAction::TestSent, $user, $detail);

        return $result;
    }

    public function handOver(Issue $issue, int $user): Issue
    {
        return $this->alone($issue, fn(): Issue => $this->doHandOver($issue, $user));
    }

    private function doHandOver(Issue $issue, int $user): Issue
    {
        $issue = $this->stateMachine->get($issue->uid);
        if ($issue->state !== IssueState::Approved) {
            throw $this->refused($issue, 'refused.notApproved');
        }
        $transport = $this->currentTransport($issue);
        $this->runChecks($issue, PreflightStage::Handover);
        $mayExist = self::mayExist($issue, $transport);
        $issue = $this->prepare($issue, $transport);
        $event = new BeforeHandoverEvent($issue, $this->payloadFactory->create($issue, $issue->handoverUuid));
        $this->eventDispatcher->dispatch($event);
        if ($event->getReason() !== '') {
            throw new HandoverRefusedException('Hand-over of issue ' . $issue->uid . ' was vetoed', $event->getReason());
        }

        $issue = $this->stateMachine->transition($issue, IssueState::HandingOver, $user);
        try {
            $reference = $this->createOrUpdate($issue, $transport, $mayExist);
        } catch (TransportException $exception) {
            $this->failed($issue, $exception, $user, match (true) {
                $exception->call === self::CREATE && $exception->kind->isUncertain() => IssueState::Unknown,
                in_array($exception->kind, [TransportErrorKind::InvalidRequest, TransportErrorKind::NoCredits], true) => IssueState::Failed,
                default => IssueState::Approved,
            });
            throw $exception;
        }
        $issue = $this->stateMachine->transition($issue, IssueState::HandedOver, $user, [
            'brevo_campaign_id' => $reference->id,
            'handed_over_at' => time(),
            'last_error' => '',
        ], LogAction::HandedOver, ['campaign' => $reference->id, 'transport' => $transport->getIdentifier()]);
        $this->eventDispatcher->dispatch(new AfterHandoverEvent($issue, $reference, $transport->isLive()));

        return $issue;
    }

    public function schedule(Issue $issue, int $user): Issue
    {
        return $this->alone($issue, fn(): Issue => $this->doSchedule($issue, $user));
    }

    private function doSchedule(Issue $issue, int $user): Issue
    {
        $issue = $this->stateMachine->get($issue->uid);
        if ($issue->state !== IssueState::HandedOver || $issue->brevoCampaignId === 0) {
            throw $this->refused($issue, 'refused.notHandedOver');
        }
        if ($issue->sendAt === null) {
            throw $this->refused($issue, 'refused.noSendDate');
        }
        if ($issue->sendAt->getTimestamp() < time() + self::MINUTES_AHEAD * 60) {
            throw $this->refused($issue, 'refused.tooSoon', ['minutes' => self::MINUTES_AHEAD]);
        }
        $transport = $this->currentTransport($issue);
        if ($issue->transport?->value !== $transport->getIdentifier()) {
            // The campaign is in the other account, or in none: it has to be handed over again.
            $this->stateMachine->transition($issue, IssueState::Approved, $user, ['brevo_campaign_id' => 0, 'handover_uuid' => '']);
            throw $this->refused($issue, 'refused.transportChanged');
        }
        // Days can lie between hand-over and schedule, and the send date may be a new one.
        $this->runChecks($issue, PreflightStage::Handover);
        $reference = self::reference($issue);
        try {
            $transport->schedule($reference, $issue->sendAt);
        } catch (TransportException $exception) {
            if (!$exception->kind->isUncertain() || !$this->isOnItsWay($transport, $reference)) {
                $this->failed($issue, $exception, $user, match ($exception->kind) {
                    TransportErrorKind::InvalidRequest, TransportErrorKind::NoCredits => IssueState::Failed,
                    TransportErrorKind::NotFound => IssueState::Approved,
                    default => IssueState::HandedOver,
                });
                throw $exception;
            }
            // The answer got lost, the request did not.
        }

        return $this->stateMachine->transition($issue, IssueState::Scheduled, $user, ['last_error' => ''], LogAction::Scheduled, ['at' => $issue->sendAt->format(DATE_ATOM)]);
    }

    public function cancelSchedule(Issue $issue, int $user): Issue
    {
        return $this->alone($issue, fn(): Issue => $this->doCancelSchedule($issue, $user));
    }

    private function doCancelSchedule(Issue $issue, int $user): Issue
    {
        $issue = $this->stateMachine->get($issue->uid);
        if ($issue->state !== IssueState::Scheduled) {
            throw $this->refused($issue, 'refused.notScheduled');
        }
        $transport = $this->transportOf($issue) ?? throw $this->refused($issue, 'refused.transportGone');
        $reference = self::reference($issue);
        try {
            $transport->cancelSchedule($reference);
        } catch (TransportException $exception) {
            if ($exception->kind !== TransportErrorKind::NotFound) {
                // Until Brevo says otherwise the mail goes out, so the issue stays "scheduled".
                $this->failed($issue, $exception, $user, IssueState::Scheduled);
                throw $exception;
            }
            $issue = $this->stateMachine->transition($issue, IssueState::HandedOver, $user, [], LogAction::Cancelled);
            $this->failed($issue, $exception, $user, IssueState::Approved);
            throw $exception;
        }

        return $this->stateMachine->transition($issue, IssueState::HandedOver, $user, ['last_error' => ''], LogAction::Cancelled);
    }

    public function lookUp(Issue $issue, int $user): Issue
    {
        return $this->alone($issue, fn(): Issue => $this->doLookUp($issue, $user));
    }

    private function doLookUp(Issue $issue, int $user): Issue
    {
        $issue = $this->stateMachine->get($issue->uid);
        if (!in_array($issue->state, [IssueState::Unknown, IssueState::HandingOver], true)) {
            throw $this->refused($issue, 'refused.state');
        }
        if ($issue->state === IssueState::HandingOver && $issue->changedAt->getTimestamp() > time() - self::CALL_IS_OVER) {
            throw $this->refused($issue, 'refused.stillRunning');
        }
        $transport = $this->transportOf($issue) ?? throw $this->refused($issue, 'refused.transportGone');
        try {
            $reference = $issue->brevoCampaignId > 0 ? self::reference($issue) : $transport->findByTag($issue->handoverUuid);
        } catch (TransportException $exception) {
            $this->failed($issue, $exception, $user, $issue->state);
            throw $exception;
        }
        if ($reference === null) {
            // The tag stays: the next hand-over looks for it once more before it creates anything.
            return $this->stateMachine->transition($issue, IssueState::Approved, $user, ['last_error' => ''], LogAction::StateChanged, ['found' => false]);
        }

        return $this->stateMachine->transition($issue, IssueState::HandedOver, $user, [
            'brevo_campaign_id' => $reference->id,
            'handed_over_at' => time(),
            'last_error' => '',
        ], LogAction::HandedOver, ['campaign' => $reference->id, 'found' => true]);
    }

    public function synchronise(Issue $issue): Issue
    {
        $issue = $this->stateMachine->get($issue->uid);
        $transport = $this->transportOf($issue);
        if ($transport === null || $issue->brevoCampaignId === 0 || !in_array($issue->state, [IssueState::HandedOver, IssueState::Scheduled, IssueState::Sent], true)) {
            return $issue;
        }
        try {
            $status = $transport->status(self::reference($issue));
        } catch (TransportException $exception) {
            $isGone = $exception->kind === TransportErrorKind::NotFound;
            $this->failed($issue, $exception, 0, match (true) {
                $isGone && $issue->state === IssueState::Scheduled => IssueState::Failed,
                $isGone && $issue->state === IssueState::HandedOver => IssueState::Approved,
                default => $issue->state,
            });
            throw $exception;
        }

        return $this->follow($issue, $status);
    }

    public function campaignUrl(Issue $issue): ?string
    {
        // Brevo documents no address of a single campaign: its start page, next to the id, is certain.
        return $issue->transport === TransportName::Brevo && $issue->brevoCampaignId > 0 ? 'https://app.brevo.com/' : null;
    }

    /**
     * One request at a time per issue. A second click on a button would otherwise create a second
     * campaign before the first has its answer.
     *
     * @template T
     *
     * @param \Closure(): T $work
     *
     * @return T
     */
    private function alone(Issue $issue, \Closure $work): mixed
    {
        $capabilities = LockingStrategyInterface::LOCK_CAPABILITY_EXCLUSIVE | LockingStrategyInterface::LOCK_CAPABILITY_NOBLOCK;
        $lock = $this->lockFactory->createLocker('webcon_newsletter-' . $issue->uid, $capabilities);
        try {
            $lock->acquire($capabilities);
        } catch (LockAcquireWouldBlockException) {
            throw $this->refused($issue, 'refused.stillRunning');
        }
        try {
            return $work();
        } finally {
            $lock->release();
        }
    }

    /** Brings the issue to where the campaign is. */
    private function follow(Issue $issue, CampaignStatus $status): Issue
    {
        $isSent = $status->state === CampaignState::Sent || ($status->state === CampaignState::Archived && $status->sentAt !== null);
        $isOnItsWay = $isSent || in_array($status->state, [CampaignState::Queued, CampaignState::InProcess, CampaignState::InReview], true);
        if ($issue->state === IssueState::HandedOver && $isOnItsWay) {
            $issue = $this->stateMachine->transition($issue, IssueState::Scheduled, 0, ['last_error' => ''], LogAction::Scheduled, ['by' => 'brevo']);
        }
        if ($issue->state === IssueState::Scheduled && in_array($status->state, [CampaignState::Draft, CampaignState::Suspended], true)) {
            return $this->stateMachine->transition($issue, IssueState::HandedOver, 0, ['last_error' => ''], LogAction::Cancelled, ['by' => 'brevo']);
        }
        if (!$isSent) {
            return $issue->lastError === '' ? $issue : $this->stateMachine->record($issue, ['last_error' => '']);
        }
        $fields = $status->statistics === null ? [] : ['statistics' => $status->statistics->toArray(), 'statistics_read_at' => time()];
        if ($issue->state === IssueState::Sent) {
            return $this->stateMachine->record($issue, [...$fields, 'last_error' => '']);
        }
        $sentAt = $status->sentAt ?? $issue->sendAt ?? new \DateTimeImmutable();

        return $this->stateMachine->transition($issue, IssueState::Sent, 0, [...$fields, 'sent_at' => $sentAt->getTimestamp(), 'last_error' => ''], LogAction::Sent);
    }

    /** Gives the issue the tag of its campaign, and forgets one that belongs to another transport. */
    private function prepare(Issue $issue, NewsletterTransportInterface $transport): Issue
    {
        $name = $transport->getIdentifier();
        if ($issue->transport?->value === $name && $issue->handoverUuid !== '') {
            return $issue;
        }

        return $this->stateMachine->record($issue, ['transport' => $name, 'brevo_campaign_id' => 0, 'handover_uuid' => Uuid::v4()->toRfc4122()]);
    }

    /** @throws TransportException */
    private function createOrUpdate(Issue $issue, NewsletterTransportInterface $transport, bool $mayExist): CampaignReference
    {
        $payload = $this->payloadFactory->create($issue, $issue->handoverUuid);
        $reference = $issue->brevoCampaignId > 0 ? self::reference($issue) : null;
        if ($reference === null && $mayExist) {
            $found = $transport->findByTag($issue->handoverUuid);
            $reference = $found === null ? null : new CampaignReference($found->id, $issue->listIds, $issue->segmentIds, $issue->exclusionListIds);
        }
        if ($reference === null) {
            return $transport->createCampaign($payload);
        }
        $transport->updateCampaign($reference, $payload);

        return $reference;
    }

    /**
     * The issue has a tag and no campaign: an earlier attempt ended without an answer. Where Brevo
     * refused to create, failed() took the tag away.
     */
    private static function mayExist(Issue $issue, NewsletterTransportInterface $transport): bool
    {
        return $issue->transport?->value === $transport->getIdentifier() && $issue->handoverUuid !== '' && $issue->brevoCampaignId === 0;
    }

    /**
     * Writes down what went wrong and where the issue goes with it.
     */
    private function failed(Issue $issue, TransportException $exception, int $user, IssueState $target): void
    {
        $fields = ['last_error' => (string)json_encode($exception->toLog(), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE)];
        if ($exception->kind === TransportErrorKind::NotFound && $issue->state !== IssueState::Sent) {
            // The next hand-over creates a new campaign.
            $fields += ['brevo_campaign_id' => 0, 'handover_uuid' => ''];
        } elseif ($exception->call === self::CREATE && !$exception->kind->isUncertain()) {
            $fields['handover_uuid'] = '';
        }
        if ($target === $issue->state) {
            // The scheduled command meets the same error every 15 minutes: one line in the timeline is enough.
            $action = $user === 0 && $issue->lastError === $fields['last_error'] ? null : LogAction::Error;
            $this->stateMachine->record($issue, $fields, $action, $user, $exception->toLog());

            return;
        }
        $this->stateMachine->transition($issue, $target, $user, $fields, LogAction::Error, $exception->toLog());
    }

    /** After a lost answer: did Brevo take the schedule? */
    private function isOnItsWay(NewsletterTransportInterface $transport, CampaignReference $reference): bool
    {
        try {
            return in_array($transport->status($reference)->state, [CampaignState::Queued, CampaignState::InProcess, CampaignState::InReview, CampaignState::Sent], true);
        } catch (TransportException) {
            return false;
        }
    }

    /** @throws HandoverRefusedException */
    private function runChecks(Issue $issue, PreflightStage $stage): void
    {
        $report = $this->preflight->run($issue, $stage);
        if ($report->isBlocked()) {
            throw new HandoverRefusedException('Issue ' . $issue->uid . ' has blocking checks', self::LABEL . 'refused.checks', ['count' => count($report->blocking())], $report);
        }
    }

    /**
     * The transport of the settings. With "brevo" set and no key, an issue is refused: a dry run in its
     * place would look like a hand-over.
     */
    private function currentTransport(Issue $issue): NewsletterTransportInterface
    {
        $site = $this->site($issue);
        if ($this->transportFactory->decide($site)->reason === TransportReason::KeyMissing) {
            throw $this->refused($issue, 'refused.keyMissing');
        }

        return $this->transportFactory->forSite($site);
    }

    /** The transport an issue was handed over with, or null when Brevo is no longer connected. */
    private function transportOf(Issue $issue): ?NewsletterTransportInterface
    {
        $site = $this->site($issue);
        if ($issue->transport === TransportName::DryRun) {
            return $this->transportFactory->dryRun($site);
        }
        $transport = $this->transportFactory->forSite($site);

        return $transport->isLive() ? $transport : null;
    }

    private static function reference(Issue $issue): CampaignReference
    {
        return new CampaignReference($issue->brevoCampaignId, $issue->listIds, $issue->segmentIds, $issue->exclusionListIds);
    }

    /**
     * @param array<string, int|string> $arguments
     */
    private function refused(Issue $issue, string $label, array $arguments = []): HandoverRefusedException
    {
        return new HandoverRefusedException('Issue ' . $issue->uid . ' refused: ' . $label, self::LABEL . $label, $arguments);
    }

    private function site(Issue $issue): Site
    {
        return $this->siteFinder->getSiteByIdentifier($issue->siteIdentifier);
    }
}
