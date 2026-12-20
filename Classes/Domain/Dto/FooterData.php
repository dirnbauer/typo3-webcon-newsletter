<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Domain\Dto;

/** The legal footer, in the order it is shown. Empty values are left out. Built by Legal\FooterDataFactory. */
final readonly class FooterData
{
    /**
     * @param string $reason why the person gets this mail
     * @param string $preferencesFormId Brevo's "update profile" form: without it there is no "Manage preferences" link
     * @param list<string> $address lines: street, postcode and city, country
     * @param string $representatives managing directors or owner
     * @param string $mediaOwner media owner, publisher and their place: filled when Austria's rules apply
     * @param bool $disclosureInImprint the imprint page is the disclosure too: the link says both
     */
    public function __construct(
        public string $reason = '',
        public string $companyName = '',
        public array $address = [],
        public string $registerCourt = '',
        public string $registerNumber = '',
        public string $vatId = '',
        public string $representatives = '',
        public string $authority = '',
        public string $chamber = '',
        public string $mediaOwner = '',
        public string $publisher = '',
        public string $publisherPlace = '',
        public string $email = '',
        public string $phone = '',
        public string $imprintUrl = '',
        public string $privacyUrl = '',
        public string $disclosureUrl = '',
        public bool $disclosureInImprint = false,
        public string $note = '',
        public string $preferencesFormId = '',
    ) {}
}
