<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Configuration;

use Webconsulting\WebconNewsletter\Domain\Enum\StatusPage;

final readonly class SignupData
{
    /**
     * @param list<int> $listIds the default list for sign-ups, fallbacks already applied
     * @param list<int> $femanagerListIds never empty when there is a default list
     * @param list<int> $topicListIds
     * @param array<string, int> $templateIds two-letter code => id of the double opt-in template, 0 when missing
     * @param array<string, int> $pages StatusPage::value => page uid, 0 when not mapped
     */
    public function __construct(
        public array $listIds = [],
        public array $femanagerListIds = [],
        public array $topicListIds = [],
        public array $templateIds = [],
        public array $pages = [],
        public bool $askTrackingConsent = false,
        public bool $storeIp = false,
        public int $requestLifetimeDays = 30,
    ) {}

    public function templateId(string $language): int
    {
        return $this->templateIds[$language] ?? 0;
    }

    public function page(StatusPage $page): int
    {
        return $this->pages[$page->value] ?? 0;
    }
}
