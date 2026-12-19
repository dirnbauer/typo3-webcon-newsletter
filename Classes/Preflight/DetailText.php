<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Preflight;

use TYPO3\CMS\Core\Authentication\BackendUserAuthentication;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;

/** The details of a result are shown as they are, so a check translates them itself. */
readonly class DetailText
{
    public function __construct(
        private LanguageServiceFactory $languageServiceFactory,
    ) {}

    public function translate(string $label): string
    {
        $user = $GLOBALS['BE_USER'] ?? null;

        return $this->languageServiceFactory->createFromUserPreferences($user instanceof BackendUserAuthentication ? $user : null)->sL($label) ?: $label;
    }
}
