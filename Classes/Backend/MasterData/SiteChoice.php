<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Backend\MasterData;

use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Core\Authentication\BackendUserAuthentication;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Site\SiteFinder;
use Webconsulting\WebconNewsletter\Support\Cast;

/**
 * The sites that use the newsletter and that the user may see, the one they worked with last, and
 * what the user may do in the master data and the client tests.
 */
readonly class SiteChoice
{
    private const string UC_KEY = 'webcon_newsletter';

    public function __construct(
        private SiteFinder $siteFinder,
    ) {}

    public function user(): ?BackendUserAuthentication
    {
        $user = $GLOBALS['BE_USER'] ?? null;

        return $user instanceof BackendUserAuthentication && is_array($user->user) ? $user : null;
    }

    public function userId(): int
    {
        return Cast::int($this->user()?->user['uid'] ?? 0);
    }

    /** One of the options under "Newsletter" in a backend group, or an administrator. */
    public function may(string $permission): bool
    {
        $user = $this->user();

        return $user !== null && ($user->isAdmin() || $user->check('custom_options', 'webcon_newsletter:' . $permission));
    }

    /**
     * @return list<Site>
     */
    public function available(): array
    {
        $user = $this->user();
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
                $sites[] = $site;
            }
        }

        return $sites;
    }

    /** The requested site, else the remembered one, else the first. */
    public function current(ServerRequestInterface $request): ?Site
    {
        $available = [];
        foreach ($this->available() as $site) {
            $available[$site->getIdentifier()] = $site;
        }
        $requested = Cast::string($request->getQueryParams()['site'] ?? '');
        $user = $this->user();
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
}
