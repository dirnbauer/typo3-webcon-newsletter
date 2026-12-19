<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Configuration;

final readonly class ClientTestData
{
    public function __construct(
        public string $service = '',
        public string $inboxAddress = '',
        public string $reportUrl = '',
        public string $apiKeyIdentifier = '',
        public int $apiKeyOwner = 0,
    ) {}
}
