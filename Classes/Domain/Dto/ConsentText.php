<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Domain\Dto;

/** What a form shows beside its checkbox, in one language. */
final readonly class ConsentText
{
    public function __construct(
        public string $consent,
        public string $purpose,
    ) {}

    /** The version of the text: the consent record keeps the same hash. */
    public function hash(): string
    {
        return self::hashOf($this->consent);
    }

    public static function hashOf(string $text): string
    {
        return hash('sha256', $text);
    }
}
