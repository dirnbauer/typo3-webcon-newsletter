<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Configuration;

/** The sender's company data, for the footer and the checks. */
final readonly class CompanyData
{
    public function __construct(
        public string $name = '',
        public string $street = '',
        public string $postcode = '',
        public string $city = '',
        public string $country = '',
        public string $registerCourt = '',
        public string $registerNumber = '',
        public string $vatId = '',
        public string $representatives = '',
        public string $authority = '',
        public string $chamber = '',
        public string $mediaOwner = '',
        public string $publisher = '',
        public string $phone = '',
        public string $email = '',
    ) {}
}
