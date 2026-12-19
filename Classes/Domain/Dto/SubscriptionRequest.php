<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Domain\Dto;

use TYPO3\CMS\Core\Site\Entity\Site;
use Webconsulting\WebconNewsletter\Domain\Enum\SignupSource;
use Webconsulting\WebconNewsletter\Domain\Enum\TrackingConsent;

/** A person asks for the newsletter through one of the forms. */
final readonly class SubscriptionRequest
{
    /**
     * @param list<int> $listIds empty means the site's default list
     * @param string $sourceReference uid or identifier of the form
     * @param string $consentText the full text the person saw, as shown
     * @param array<string, string|int|float|bool> $attributes contact attributes from an allow-list
     * @param int $frontendUser uid in fe_users, 0 without an account
     * @param string $clientAddress for the rate limit. Stored only when "newsletter.signup.storeIp" is on
     */
    public function __construct(
        public Site $site,
        #[\SensitiveParameter]
        public string $email,
        public SignupSource $source,
        public string $sourceReference,
        public int $pageUid,
        public int $languageId,
        public string $consentText,
        public array $listIds = [],
        public array $attributes = [],
        public TrackingConsent $trackingConsent = TrackingConsent::NotAsked,
        public int $frontendUser = 0,
        public string $clientAddress = '',
    ) {}
}
