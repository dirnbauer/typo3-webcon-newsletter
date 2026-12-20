<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Domain\Model;

use Webconsulting\WebconNewsletter\Domain\Enum\AiState;
use Webconsulting\WebconNewsletter\Domain\Enum\TextSource;
use Webconsulting\WebconNewsletter\Support\Cast;

/** One page or record of an issue, with the editor's title and text. */
final readonly class IssueItem
{
    public function __construct(
        public int $uid,
        public int $issue,
        public int $sorting,
        public string $source,
        public string $recordTable,
        public int $recordUid,
        public string $origin,
        public string $title,
        public string $text,
        public TextSource $textSource,
        /** Open suggestion of the AI. Never rendered. */
        public string $aiDraft,
        public AiState $aiState,
        public string $aiModel,
        public ?\DateTimeImmutable $aiGeneratedAt,
        public int $aiAcceptedBy,
        public ?\DateTimeImmutable $aiAcceptedAt,
        public bool $showImage,
        public int $imageFileUid,
        public string $url,
        public ?\DateTimeImmutable $recordDate,
        /** Unchecked in step 2: kept, but not part of the mail. */
        public bool $excluded,
        public int $aiImageFileUid = 0,
        public string $aiImageAlt = '',
    ) {}

    /**
     * @param array<string, mixed> $row
     */
    public static function fromRow(array $row): self
    {
        return new self(
            uid: Cast::int($row['uid'] ?? 0),
            issue: Cast::int($row['issue'] ?? 0),
            sorting: Cast::int($row['sorting'] ?? 0),
            source: Cast::string($row['source'] ?? ''),
            recordTable: Cast::string($row['record_table'] ?? ''),
            recordUid: Cast::int($row['record_uid'] ?? 0),
            origin: Cast::string($row['origin'] ?? ''),
            title: Cast::string($row['title'] ?? ''),
            text: Cast::string($row['text'] ?? ''),
            textSource: TextSource::tryFrom(Cast::string($row['text_source'] ?? '')) ?? TextSource::None,
            aiDraft: Cast::string($row['ai_draft'] ?? ''),
            aiState: AiState::tryFrom(Cast::string($row['ai_state'] ?? '')) ?? AiState::None,
            aiModel: Cast::string($row['ai_model'] ?? ''),
            aiGeneratedAt: Cast::time($row['ai_generated_at'] ?? 0),
            aiAcceptedBy: Cast::int($row['ai_accepted_by'] ?? 0),
            aiAcceptedAt: Cast::time($row['ai_accepted_at'] ?? 0),
            showImage: Cast::bool($row['show_image'] ?? false),
            imageFileUid: Cast::int($row['image_file'] ?? 0),
            url: Cast::string($row['url'] ?? ''),
            recordDate: Cast::time($row['record_date'] ?? 0),
            aiImageFileUid: Cast::int($row['ai_image_file'] ?? 0),
            aiImageAlt: Cast::string($row['ai_image_alt'] ?? ''),
            excluded: Cast::bool($row['excluded'] ?? false),
        );
    }

    /** "pages:12", the same key as Candidate::key(). */
    public function key(): string
    {
        return $this->recordTable . ':' . $this->recordUid;
    }

    public function picture(): int
    {
        return $this->imageFileUid ?: $this->aiImageFileUid;
    }

    public function hasOpenDraft(): bool
    {
        return $this->aiState === AiState::Draft;
    }
}
