<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Domain\Dto;

/** What the AI gets to read about one item. All of it is public. */
final readonly class SourceText
{
    public function __construct(
        public string $title,
        /** Plain text without the title. */
        public string $body,
    ) {}
}
