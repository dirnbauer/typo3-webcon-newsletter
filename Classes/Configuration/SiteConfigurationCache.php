<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Configuration;

use TYPO3\CMS\Core\Cache\CacheManager;
use TYPO3\CMS\Core\Site\SiteFinder;

/**
 * Makes TYPO3 read the site configuration from the files again without flushing the whole "core"
 * cache, as the core's own settings writer does. Only the resolved site configuration depends on
 * settings.yaml.
 */
readonly class SiteConfigurationCache
{
    /** SiteConfiguration::CACHE_IDENTIFIER, private in the core. */
    private const string ENTRY = 'sites-configuration';

    public function __construct(
        private CacheManager $cacheManager,
        private SiteFinder $siteFinder,
    ) {}

    public function refresh(): void
    {
        $this->cacheManager->getCache('core')->remove(self::ENTRY);
        $this->siteFinder->getAllSites(false);
    }
}
