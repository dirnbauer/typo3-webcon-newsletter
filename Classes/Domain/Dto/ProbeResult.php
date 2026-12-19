<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Domain\Dto;

/** What a web server said about an address. */
final readonly class ProbeResult
{
    public function __construct(
        public int $status,
        /** "image/jpeg", without parameters. */
        public string $contentType = '',
        /** Bytes, 0 when the server does not say. */
        public int $length = 0,
    ) {}
}
