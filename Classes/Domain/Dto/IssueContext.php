<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Domain\Dto;

use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Site\Entity\SiteLanguage;

/** What a source needs to know to check one stored record again. */
final readonly class IssueContext
{
    public function __construct(
        public Site $site,
        public SiteLanguage $language,
        public \DateTimeImmutable $issueDate,
        public \DateTimeImmutable $sendDate,
    ) {}
}
