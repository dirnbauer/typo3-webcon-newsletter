<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Transport;

use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Mail\MailerInterface;
use TYPO3\CMS\Core\Mail\MailMessage;
use TYPO3\CMS\Core\Registry;
use Webconsulting\WebconNewsletter\Contract\NewsletterTransportInterface;
use Webconsulting\WebconNewsletter\Domain\Dto\AccountInfo;
use Webconsulting\WebconNewsletter\Domain\Dto\CampaignPayload;
use Webconsulting\WebconNewsletter\Domain\Dto\CampaignReference;
use Webconsulting\WebconNewsletter\Domain\Dto\CampaignStatistics;
use Webconsulting\WebconNewsletter\Domain\Dto\CampaignStatus;
use Webconsulting\WebconNewsletter\Domain\Dto\ContactFolder;
use Webconsulting\WebconNewsletter\Domain\Dto\ContactInfo;
use Webconsulting\WebconNewsletter\Domain\Dto\DoubleOptInRequest;
use Webconsulting\WebconNewsletter\Domain\Dto\RecipientList;
use Webconsulting\WebconNewsletter\Domain\Dto\Segment;
use Webconsulting\WebconNewsletter\Domain\Dto\SegmentCount;
use Webconsulting\WebconNewsletter\Domain\Dto\Sender;
use Webconsulting\WebconNewsletter\Domain\Dto\SendingDomain;
use Webconsulting\WebconNewsletter\Domain\Dto\TestResult;
use Webconsulting\WebconNewsletter\Domain\Enum\CampaignState;
use Webconsulting\WebconNewsletter\Domain\Enum\ConsentState;
use Webconsulting\WebconNewsletter\Domain\Enum\IssueState;
use Webconsulting\WebconNewsletter\Domain\Enum\LogAction;
use Webconsulting\WebconNewsletter\Domain\Exception\TransportException;
use Webconsulting\WebconNewsletter\Domain\Enum\TransportErrorKind;
use Webconsulting\WebconNewsletter\Domain\Model\Issue;
use Webconsulting\WebconNewsletter\Domain\Repository\LogRepository;
use Webconsulting\WebconNewsletter\Support\Cast;

/**
 * The default transport. It makes no HTTP request at all: lists, sender and counts are fictional,
 * payloads go to the log, and what would happen at Brevo is read from the extension's own tables.
 */
final class DryRunTransport implements NewsletterTransportInterface
{
    /** Campaign id of an issue: this number plus the uid of the issue. */
    public const int FIRST_CAMPAIGN_ID = 900000;
    private const string REGISTRY = 'webcon_newsletter';

    /** @var array<int, CampaignPayload> what sendTest() hands to the local mail catcher */
    private array $payloads = [];

    public function __construct(
        private readonly string $siteIdentifier,
        private readonly ConnectionPool $connectionPool,
        private readonly Registry $registry,
        private readonly MailerInterface $mailer,
    ) {}

    public function getIdentifier(): string
    {
        return 'dryrun';
    }

    public function isLive(): bool
    {
        return false;
    }

    public function account(): AccountInfo
    {
        return new AccountInfo('Dry run (fictional account)', 'demo@example.org', 'dry run', null, true);
    }

    public function senders(): array
    {
        return [new Sender(1, 'Demo sender (fictional)', 'newsletter@example.org', true)];
    }

    public function domains(): array
    {
        return [new SendingDomain(1, 'example.org', true, true)];
    }

    public function lists(): array
    {
        $lists = [
            new RecipientList(1, 'Demo list A (fictional)', 1, 120),
            new RecipientList(2, 'Demo list B (fictional)', 1, 45),
            new RecipientList(3, 'Demo list C (fictional)', 1, 8),
        ];
        foreach ($this->createdLists() as $index => $name) {
            $lists[] = new RecipientList(4 + $index, $name, 1, 0);
        }

        return $lists;
    }

    public function segments(): array
    {
        return [new Segment(1, 'Demo segment (fictional)', 'Demo')];
    }

    public function segmentCount(int $id): SegmentCount
    {
        return new SegmentCount($id, 30, 'computed');
    }

    public function createCampaign(CampaignPayload $payload): CampaignReference
    {
        $issue = $this->issue(['handover_uuid' => $payload->tag]);
        $reference = new CampaignReference(self::FIRST_CAMPAIGN_ID + ($issue->uid ?? 0), $payload->listIds, $payload->segmentIds, $payload->exclusionListIds);
        $this->keep('createCampaign', $issue, $reference, $payload);

        return $reference;
    }

    public function updateCampaign(CampaignReference $ref, CampaignPayload $payload): void
    {
        $this->keep('updateCampaign', $this->issue(['handover_uuid' => $payload->tag]), $ref, $payload);
    }

    /** Recorded by the caller. Delivered only to a mail catcher on this machine, such as Mailpit. */
    public function sendTest(CampaignReference $ref, array $addresses): TestResult
    {
        $payload = $this->payloads[$ref->id] ?? null;
        if ($payload !== null && self::mailIsCaughtLocally()) {
            foreach ($addresses as $address) {
                $mail = new MailMessage();
                $mail->from('newsletter@example.org')
                    ->to($address)
                    ->subject('[Dry run] ' . $payload->subject)
                    ->html($payload->htmlContent);
                $this->mailer->send($mail);
            }
        }

        return new TestResult(sent: $addresses, dryRun: true);
    }

    public function schedule(CampaignReference $ref, \DateTimeImmutable $at): void
    {
        $this->log('schedule', $this->issue(['brevo_campaign_id' => $ref->id]), ['at' => $at->format(DATE_ATOM)]);
    }

    public function cancelSchedule(CampaignReference $ref): void
    {
        $this->log('cancelSchedule', $this->issue(['brevo_campaign_id' => $ref->id]), []);
    }

    public function status(CampaignReference $ref): CampaignStatus
    {
        $issue = $this->issue(['brevo_campaign_id' => $ref->id]) ?? throw new TransportException(TransportErrorKind::NotFound, 'status', 404);
        if ($issue->state === IssueState::Sent || ($issue->state === IssueState::Scheduled && $issue->sendAt !== null && $issue->sendAt <= new \DateTimeImmutable())) {
            $contacts = array_sum(array_map(
                static fn(RecipientList $list): int => in_array($list->id, $issue->listIds, true) ? $list->contacts : 0,
                $this->lists(),
            ));

            return new CampaignStatus(CampaignState::Sent, $issue->sentAt ?? $issue->sendAt, new CampaignStatistics(delivered: $contacts));
        }

        return new CampaignStatus($issue->state === IssueState::Scheduled ? CampaignState::Queued : CampaignState::Draft);
    }

    public function findByTag(string $tag): ?CampaignReference
    {
        $issue = $this->issue(['handover_uuid' => $tag]);

        return $issue === null || $issue->brevoCampaignId === 0
            ? null
            : new CampaignReference($issue->brevoCampaignId, $issue->listIds, $issue->segmentIds, $issue->exclusionListIds);
    }

    /** No mail exists in the dry run: the demo button on the status page stands in for the click. */
    public function requestDoubleOptIn(DoubleOptInRequest $request): void {}

    public function removeFromLists(string $email, array $listIds): void {}

    /** A confirmed consent record stands in for the contact in Brevo. */
    public function contact(string $email): ?ContactInfo
    {
        $rows = $this->connectionPool->getConnectionForTable('tx_webconnewsletter_consent')
            ->select(['list_ids', 'state'], 'tx_webconnewsletter_consent', ['site_identifier' => $this->siteIdentifier, 'email' => $email], [], ['uid' => 'ASC'])
            ->fetchAllAssociative();
        $listIds = [];
        $known = false;
        foreach ($rows as $row) {
            $ids = Cast::uids(Cast::json($row['list_ids']));
            $state = ConsentState::tryFrom(Cast::string($row['state']));
            if ($state === ConsentState::Confirmed) {
                $listIds = array_values(array_unique([...$listIds, ...$ids]));
                $known = true;
            } elseif ($state === ConsentState::Withdrawn) {
                $listIds = array_values(array_diff($listIds, $ids));
                $known = true;
            }
        }

        return $known ? new ContactInfo($listIds, false, []) : null;
    }

    public function folders(): array
    {
        return [new ContactFolder(1, 'Demo folder (fictional)')];
    }

    public function createList(string $name, int $folderId): RecipientList
    {
        $created = [...$this->createdLists(), $name . ' (dry run)'];
        $this->registry->set(self::REGISTRY, 'dryrun.lists.' . $this->siteIdentifier, $created);

        return new RecipientList(3 + count($created), $name . ' (dry run)', $folderId, 0);
    }

    public static function forgetLists(Registry $registry, string $siteIdentifier): void
    {
        $registry->remove(self::REGISTRY, 'dryrun.lists.' . $siteIdentifier);
    }

    /** Only a catcher on this machine: a real server would turn the demo into an open relay. */
    public static function mailIsCaughtLocally(): bool
    {
        $mail = Cast::map($GLOBALS['TYPO3_CONF_VARS']['MAIL'] ?? []);
        $transport = Cast::string($mail['transport'] ?? '');
        if (in_array($transport, ['null', 'mbox'], true)) {
            return true;
        }

        return $transport === 'smtp'
            && preg_match('/^(localhost|127\.0\.0\.1|\[::1\]|mailpit|mailhog):1025$/', Cast::string($mail['transport_smtp_server'] ?? '')) === 1;
    }

    private function keep(string $call, ?Issue $issue, CampaignReference $reference, CampaignPayload $payload): void
    {
        $this->payloads[$reference->id] = $payload;
        $detail = get_object_vars($payload);
        // The HTML is in the issue's snapshot. Its size and hash say whether it is the same.
        unset($detail['htmlContent'], $detail['replyTo']);
        $this->log($call, $issue, [...$detail, 'htmlBytes' => strlen($payload->htmlContent), 'htmlHash' => hash('sha256', $payload->htmlContent)]);
    }

    /**
     * @param array<string, mixed> $detail
     */
    private function log(string $call, ?Issue $issue, array $detail): void
    {
        if ($issue !== null) {
            (new LogRepository($this->connectionPool))->add($issue->uid, $issue->pid, LogAction::DryRun, 0, ['call' => $call, ...$detail]);
        }
    }

    /**
     * @param array<string, int|string> $where
     */
    private function issue(array $where): ?Issue
    {
        $row = $this->connectionPool->getConnectionForTable('tx_webconnewsletter_issue')
            ->select(['*'], 'tx_webconnewsletter_issue', [...$where, 'site_identifier' => $this->siteIdentifier, 'deleted' => 0])
            ->fetchAssociative();

        return is_array($row) ? Issue::fromRow(Cast::map($row)) : null;
    }

    /**
     * @return list<string>
     */
    private function createdLists(): array
    {
        return Cast::strings($this->registry->get(self::REGISTRY, 'dryrun.lists.' . $this->siteIdentifier, []));
    }
}
