<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Backend;

use TYPO3\CMS\Core\Localization\LanguageService;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use Webconsulting\WebconNewsletter\Domain\Exception\NewsletterException;

/** Labels in the backend user's language, with ICU arguments filled in. */
readonly class Labels
{
    private const string GENERIC_ERROR_LABEL = 'webcon_newsletter.domain:error.unexpected';
    private const string GENERIC_ERROR_FALLBACK = 'An unexpected error occurred.';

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

    /** Translates a domain exception label, falling back to a safe generic message when untranslated. */
    public function exception(NewsletterException $exception): string
    {
        $message = $this->translateLabel($exception->label(), $exception->arguments());
        if ($message !== '') {
            return $message;
        }

        return $this->translateLabel(self::GENERIC_ERROR_LABEL) ?: self::GENERIC_ERROR_FALLBACK;
    }

    /**
     * Resolves a label reference and treats empty strings, unchanged references (TYPO3 v14's
     * LanguageService::sL() return value for missing keys) and raw LLL: prefixes as missing.
     *
     * @param array<string|int, string|int|float> $arguments
     */
    private function translateLabel(string $reference, array $arguments = []): string
    {
        if ($reference === '') {
            return '';
        }
        $translated = $this->get($reference, $arguments);
        if ($translated === '' || $translated === $reference || str_starts_with($translated, 'LLL:')) {
            return '';
        }

        return $translated;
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
