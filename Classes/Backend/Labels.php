<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Backend;

use TYPO3\CMS\Core\Localization\LanguageService;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;

/** Labels in the backend user's language, with ICU arguments filled in. */
readonly class Labels
{
    public function __construct(
        private LanguageServiceFactory $languageServiceFactory,
    ) {}

    /**
     * @param string $reference "webcon_newsletter.wizard:step1.name", or a text that is no reference
     * @param array<string|int, string|int|float> $arguments
     */
    public function get(string $reference, array $arguments = []): string
    {
        $language = $this->language();
        $text = $language->sL($reference);
        if ($text === '') {
            // Not a label: a preset's plain text label, for example.
            return str_starts_with($reference, 'webcon_newsletter.') || str_starts_with($reference, 'LLL:') ? '' : $reference;
        }
        if ($arguments === []) {
            return $text;
        }
        $formatted = \MessageFormatter::formatMessage($this->locale(), $text, $arguments);

        return $formatted === false ? $text : $formatted;
    }

    public function locale(): string
    {
        return (string)($this->language()->getLocale() ?? 'en');
    }

    public function date(?\DateTimeInterface $date, bool $withTime = false): string
    {
        if ($date === null) {
            return '';
        }
        $formatter = new \IntlDateFormatter($this->locale(), \IntlDateFormatter::MEDIUM, $withTime ? \IntlDateFormatter::SHORT : \IntlDateFormatter::NONE, $date->getTimezone());

        return (string)$formatter->format($date);
    }

    private function language(): LanguageService
    {
        $language = $GLOBALS['LANG'] ?? null;

        return $language instanceof LanguageService ? $language : $this->languageServiceFactory->createFromUserPreferences($GLOBALS['BE_USER'] ?? null);
    }
}
