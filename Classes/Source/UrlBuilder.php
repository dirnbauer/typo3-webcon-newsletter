<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Source;

use TYPO3\CMS\Core\Routing\InvalidRouteArgumentsException;
use TYPO3\CMS\Core\Routing\RouterInterface;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Site\Entity\SiteLanguage;

/** Absolute URLs for the mail, built with the site's router. */
readonly class UrlBuilder
{
    /**
     * @param int $pageUid uid of the page in the default language
     * @param array<string, mixed> $arguments arguments of a plugin, resolved by the site's route enhancers
     *
     * @return string|null an absolute https URL, or null when the site cannot give one
     */
    public function page(Site $site, SiteLanguage $language, int $pageUid, array $arguments = []): ?string
    {
        // Nobody without a backend login sees a disabled language.
        if ($pageUid <= 0 || !$language->isEnabled()) {
            return null;
        }
        try {
            $url = (string)$site->getRouter()->generateUri($pageUid, [...$arguments, '_language' => $language], '', RouterInterface::ABSOLUTE_URL);
        } catch (InvalidRouteArgumentsException) {
            return null;
        }

        return self::isPublic($url) ? $url : null;
    }

    public static function isPublic(string $url): bool
    {
        $parts = parse_url($url);

        return is_array($parts) && ($parts['scheme'] ?? '') === 'https' && ($parts['host'] ?? '') !== '';
    }
}
