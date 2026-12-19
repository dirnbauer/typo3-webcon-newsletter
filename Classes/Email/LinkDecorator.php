<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Email;

use TYPO3\CMS\Core\Site\Entity\Site;
use Webconsulting\WebconNewsletter\Configuration\UtmData;

/**
 * Checks the links of the mail and marks those to the site itself with UTM parameters. The
 * parameters name the issue, never the reader: every recipient gets the same URL.
 */
class LinkDecorator
{
    /**
     * @return string the URL to write, or an empty string when it is not an absolute https URL
     */
    public function decorate(string $url, Site $site, UtmData $utm): string
    {
        $url = trim($url);
        $parts = parse_url($url);
        if (!is_array($parts) || strtolower($parts['scheme'] ?? '') !== 'https' || ($parts['host'] ?? '') === '') {
            return '';
        }
        if (!$utm->enabled || !in_array(strtolower($parts['host']), $this->ownHosts($site), true)) {
            return $url;
        }
        parse_str($parts['query'] ?? '', $query);
        $added = array_filter(
            ['utm_source' => $utm->source, 'utm_medium' => $utm->medium, 'utm_campaign' => $utm->campaign],
            static fn(string $value, string $name): bool => $value !== '' && !isset($query[$name]),
            ARRAY_FILTER_USE_BOTH,
        );
        if ($added === []) {
            return $url;
        }
        $hash = strpos($url, '#');
        $base = $hash === false ? $url : substr($url, 0, $hash);
        $fragment = $hash === false ? '' : substr($url, $hash);

        return $base . (str_contains($base, '?') ? '&' : '?') . http_build_query($added, '', '&', PHP_QUERY_RFC3986) . $fragment;
    }

    /** A link an editor typed into the introduction: https as above, or a mail address. */
    public function editorial(string $url, Site $site, UtmData $utm): string
    {
        $url = trim($url);
        if (preg_match('/^mailto:[^\s<>"]+@[^\s<>"]+$/i', $url) === 1) {
            return $url;
        }

        return $this->decorate($url, $site, $utm);
    }

    /**
     * @return list<string>
     */
    private function ownHosts(Site $site): array
    {
        $hosts = [strtolower($site->getBase()->getHost())];
        foreach ($site->getAllLanguages() as $language) {
            $hosts[] = strtolower($language->getBase()->getHost());
        }

        return array_values(array_unique(array_filter($hosts, static fn(string $host): bool => $host !== '')));
    }
}
