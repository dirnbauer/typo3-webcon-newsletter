<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Backend;

use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Site\SiteFinder;
use Webconsulting\WebconNewsletter\Support\Cast;

/**
 * The sites that use the newsletter and that the user may see, and the one they worked with last.
 * An issue belongs to a site, so the modules have a site selector where others have a page tree.
 */
readonly class SiteSelection
{
    private const string UC_KEY = 'webcon_newsletter';

    public function __construct(
        private SiteFinder $siteFinder,
        private Access $access,
    ) {}

    /**
     * @return array<string, Site> by identifier
     */
    public function available(): array
    {
        $user = $this->access->user();
        if ($user === null) {
            return [];
        }
        $sites = [];
        foreach ($this->siteFinder->getAllSites() as $site) {
            // The set is on: its settings are defined.
            if (!$site->getSettings()->has('newsletter.transport')) {
                continue;
            }
            if ($user->isAdmin() || $user->isInWebMount($site->getRootPageId()) !== null) {
                $sites[$site->getIdentifier()] = $site;
            }
        }

        return $sites;
    }

    public function find(string $identifier): ?Site
    {
        return $this->available()[$identifier] ?? null;
    }

    /** The requested site, else the remembered one, else the first. */
    public function current(ServerRequestInterface $request): ?Site
    {
        $available = $this->available();
        $requested = Cast::string($request->getQueryParams()['site'] ?? '');
        $user = $this->access->user();
        $stored = Cast::map($user?->uc[self::UC_KEY] ?? []);
        if (isset($available[$requested])) {
            if ($user !== null && ($stored['site'] ?? null) !== $requested) {
                $stored['site'] = $requested;
                $user->uc[self::UC_KEY] = $stored;
                $user->writeUC();
            }

            return $available[$requested];
        }

        return $available[Cast::string($stored['site'] ?? '')] ?? array_values($available)[0] ?? null;
    }

    public static function label(Site $site): string
    {
        $title = trim(Cast::string($site->getConfiguration()['websiteTitle'] ?? ''));

        return $title !== '' ? $title : $site->getIdentifier();
    }
}
