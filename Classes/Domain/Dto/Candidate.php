<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Domain\Dto;

use Webconsulting\WebconNewsletter\Domain\Enum\LeftOutReason;
use Webconsulting\WebconNewsletter\Domain\Enum\TextSource;

/** A record a source found: part of the issue, or left out with a reason. */
final readonly class Candidate
{
    /**
     * @param string $source identifier of the content source
     * @param int $uid uid of the record in the default language
     * @param string $url absolute https URL in the issue's language, empty when left out
     * @param int $imageFileUid uid in sys_file, 0 without an image
     * @param string $origin "fixed", "node:<uid>", "folder:<uid>" or "preset:<key>". The collector sets it
     * @param bool $noIndex the page tells search engines not to index it: included, with a warning
     */
    public function __construct(
        public string $source,
        public string $table,
        public int $uid,
        public string $title,
        public string $text = '',
        public TextSource $textSource = TextSource::None,
        public string $url = '',
        public ?\DateTimeImmutable $date = null,
        public int $imageFileUid = 0,
        public ?LeftOutReason $leftOutReason = null,
        public string $origin = '',
        public bool $noIndex = false,
        public ?EarlierUse $earlierUse = null,
    ) {}

    /** Identifies the record in forms and lists: "pages:12". */
    public function key(): string
    {
        return $this->table . ':' . $this->uid;
    }

    public function isIncluded(): bool
    {
        return $this->leftOutReason === null;
    }

    /** The checkbox in step 2: a record that was already sent starts unchecked. */
    public function isCheckedByDefault(): bool
    {
        return $this->isIncluded() && $this->earlierUse === null;
    }

    public function leftOut(LeftOutReason $reason): self
    {
        return new self(...[...get_object_vars($this), 'leftOutReason' => $reason]);
    }

    public function withOrigin(string $origin): self
    {
        return new self(...[...get_object_vars($this), 'origin' => $origin]);
    }

    public function withEarlierUse(?EarlierUse $earlierUse): self
    {
        return new self(...[...get_object_vars($this), 'earlierUse' => $earlierUse]);
    }
}
