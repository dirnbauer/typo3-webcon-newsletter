<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Domain\Dto;

/** What Brevo knows about one address. Never stored and never logged. */
final readonly class ContactInfo
{
    /**
     * @param list<int> $listIds the lists the contact is in
     * @param bool $blocked Brevo's "emailBlacklisted"
     * @param list<int> $unsubscribedListIds Brevo's "listUnsubscribed"
     */
    public function __construct(
        public array $listIds,
        public bool $blocked,
        public array $unsubscribedListIds,
    ) {}
}
