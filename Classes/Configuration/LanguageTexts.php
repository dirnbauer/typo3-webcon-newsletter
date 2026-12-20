<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Configuration;

/** The standard texts of one language. Placeholders are still in them: see TextPlaceholders. */
final readonly class LanguageTexts
{
    /**
     * @param string $language two-letter code: en, de, zh or hu
     * @param array<int, string> $topics id of the list => name of the topic
     */
    public function __construct(
        public string $language,
        public string $intro = '',
        public string $reason = '',
        public string $closing = '',
        public string $consent = '',
        public string $purpose = '',
        public array $topics = [],
        public string $footerNote = '',
    ) {}
}
