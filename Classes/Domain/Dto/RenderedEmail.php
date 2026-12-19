<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Domain\Dto;

final readonly class RenderedEmail
{
    public function __construct(
        public string $html,
        public string $text,
    ) {}

    public function bytes(): int
    {
        return strlen($this->html);
    }

    /** SHA-256 of the HTML: what an approval is tied to. */
    public function hash(): string
    {
        return hash('sha256', $this->html);
    }
}
