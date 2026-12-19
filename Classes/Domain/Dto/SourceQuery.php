<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Domain\Dto;

use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Site\Entity\SiteLanguage;
use Webconsulting\WebconNewsletter\Domain\Enum\AgeDirection;
use Webconsulting\WebconNewsletter\Domain\Enum\SourceMode;

/** One question to one content source. */
final readonly class SourceQuery
{
    /**
     * @param list<int> $uids records (fixed) or pages (container)
     * @param int $depth levels below the uids, 1 to 4. For news folders 0 means: without subfolders
     * @param int|null $ageDays null means: no age filter
     * @param \DateTimeImmutable $referenceDate the issue date: what "newer than 30 days" counts from
     * @param \DateTimeImmutable $sendDate when the mail goes out. A record must be published then
     * @param array<string, string> $options keys of a preset the extension does not know itself
     */
    public function __construct(
        public Site $site,
        public SiteLanguage $language,
        public SourceMode $mode,
        public array $uids,
        public int $depth,
        public ?int $ageDays,
        public AgeDirection $direction,
        public \DateTimeImmutable $referenceDate,
        public \DateTimeImmutable $sendDate,
        public array $options = [],
    ) {}

    public function context(): IssueContext
    {
        return new IssueContext($this->site, $this->language, $this->referenceDate, $this->sendDate);
    }
}
