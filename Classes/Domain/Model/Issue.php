<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Domain\Model;

use Webconsulting\WebconNewsletter\Domain\Dto\SourceSelection;
use Webconsulting\WebconNewsletter\Domain\Enum\IssueState;
use Webconsulting\WebconNewsletter\Domain\Enum\TransportName;
use Webconsulting\WebconNewsletter\Support\Cast;

/**
 * One newsletter issue, as it was read. Changes go through IssueRepository::update() (content) and
 * IssueStateMachine (state), which both return the issue as it is afterwards.
 */
final readonly class Issue
{
    /**
     * @param list<SourceSelection> $sources
     * @param list<int> $listIds
     * @param list<int> $segmentIds
     * @param list<int> $exclusionListIds
     * @param array<string, int> $statistics
     */
    public function __construct(
        public int $uid,
        public int $pid,
        public string $siteIdentifier,
        public string $title,
        public string $occasion,
        public int $languageId,
        public \DateTimeImmutable $issueDate,
        public ?\DateTimeImmutable $sendAt,
        public string $subject,
        public string $preheader,
        public string $intro,
        public array $sources,
        public array $listIds,
        public array $segmentIds,
        public array $exclusionListIds,
        public int $senderId,
        public string $replyTo,
        public int $consentConfirmedBy,
        public ?\DateTimeImmutable $consentConfirmedAt,
        public string $preset,
        public IssueState $state,
        public ?TransportName $transport,
        public string $handoverUuid,
        public int $brevoCampaignId,
        public string $htmlSnapshot,
        public string $textSnapshot,
        public string $contentHash,
        public int $htmlBytes,
        public int $approvedBy,
        public ?\DateTimeImmutable $approvedAt,
        public int $editedBy,
        public ?\DateTimeImmutable $editedAt,
        public ?\DateTimeImmutable $testSentAt,
        public ?\DateTimeImmutable $handedOverAt,
        public ?\DateTimeImmutable $sentAt,
        public string $lastError,
        public array $statistics,
        public ?\DateTimeImmutable $statisticsReadAt,
        public int $createdBy,
        public \DateTimeImmutable $createdAt,
        public \DateTimeImmutable $changedAt,
    ) {}

    /**
     * @param array<string, mixed> $row
     */
    public static function fromRow(array $row): self
    {
        $date = Cast::string($row['issue_date'] ?? '');

        return new self(
            uid: Cast::int($row['uid'] ?? 0),
            pid: Cast::int($row['pid'] ?? 0),
            siteIdentifier: Cast::string($row['site_identifier'] ?? ''),
            title: Cast::string($row['title'] ?? ''),
            occasion: Cast::string($row['occasion'] ?? ''),
            languageId: Cast::int($row['sys_language_uid'] ?? 0),
            // A day, not a moment: noon keeps it the same day in every time zone.
            issueDate: new \DateTimeImmutable(($date === '' ? date('Y-m-d') : substr($date, 0, 10)) . ' 12:00:00'),
            sendAt: Cast::time($row['send_at'] ?? 0),
            subject: Cast::string($row['subject'] ?? ''),
            preheader: Cast::string($row['preheader'] ?? ''),
            intro: Cast::string($row['intro'] ?? ''),
            sources: array_map(SourceSelection::fromArray(...), Cast::listOfMaps(Cast::json($row['sources'] ?? null))),
            listIds: Cast::uids(Cast::json($row['list_ids'] ?? null)),
            segmentIds: Cast::uids(Cast::json($row['segment_ids'] ?? null)),
            exclusionListIds: Cast::uids(Cast::json($row['exclusion_list_ids'] ?? null)),
            senderId: Cast::int($row['sender_id'] ?? 0),
            replyTo: Cast::string($row['reply_to'] ?? ''),
            consentConfirmedBy: Cast::int($row['consent_confirmed_by'] ?? 0),
            consentConfirmedAt: Cast::time($row['consent_confirmed_at'] ?? 0),
            preset: Cast::string($row['preset'] ?? ''),
            state: IssueState::tryFrom(Cast::string($row['state'] ?? '')) ?? IssueState::Draft,
            transport: TransportName::tryFrom(Cast::string($row['transport'] ?? '')),
            handoverUuid: Cast::string($row['handover_uuid'] ?? ''),
            brevoCampaignId: Cast::int($row['brevo_campaign_id'] ?? 0),
            htmlSnapshot: Cast::string($row['html_snapshot'] ?? ''),
            textSnapshot: Cast::string($row['text_snapshot'] ?? ''),
            contentHash: Cast::string($row['content_hash'] ?? ''),
            htmlBytes: Cast::int($row['html_bytes'] ?? 0),
            approvedBy: Cast::int($row['approved_by'] ?? 0),
            approvedAt: Cast::time($row['approved_at'] ?? 0),
            editedBy: Cast::int($row['edited_by'] ?? 0),
            editedAt: Cast::time($row['edited_at'] ?? 0),
            testSentAt: Cast::time($row['test_sent_at'] ?? 0),
            handedOverAt: Cast::time($row['handed_over_at'] ?? 0),
            sentAt: Cast::time($row['sent_at'] ?? 0),
            lastError: Cast::string($row['last_error'] ?? ''),
            statistics: array_map(Cast::int(...), Cast::map(Cast::json($row['statistics'] ?? null))),
            statisticsReadAt: Cast::time($row['statistics_read_at'] ?? 0),
            createdBy: Cast::int($row['cruser_id'] ?? 0),
            createdAt: Cast::time($row['crdate'] ?? 0) ?? new \DateTimeImmutable('@0'),
            changedAt: Cast::time($row['tstamp'] ?? 0) ?? new \DateTimeImmutable('@0'),
        );
    }

    /** A test mail was sent and nothing changed since. */
    public function isTested(): bool
    {
        return $this->testSentAt !== null && ($this->editedAt === null || $this->testSentAt >= $this->editedAt);
    }

    /** When the mail is meant to go out: until the editor decides, the issue date, but never the past. */
    public function plannedSendDate(): \DateTimeImmutable
    {
        return $this->sendAt ?? max($this->issueDate, new \DateTimeImmutable());
    }
}
