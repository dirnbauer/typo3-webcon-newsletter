<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Configuration;

final readonly class UtmData
{
    public function __construct(
        public bool $enabled = true,
        public string $source = 'newsletter',
        public string $medium = 'email',
        /** Filled per issue by EmailDocumentFactory: a slug of the issue's name. */
        public string $campaign = '',
    ) {}
}
