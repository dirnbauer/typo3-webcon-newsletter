<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Transport\Brevo;

use Psr\Http\Message\ResponseInterface;
use TYPO3\CMS\Core\Cache\Frontend\FrontendInterface;
use Webconsulting\WebconNewsletter\Support\Cast;

/**
 * What Brevo's "x-sib-ratelimit-*" headers said last, per site. Calls below /contacts/ have a limit
 * of their own (36,000 an hour), all others share 100 an hour.
 */
final readonly class RateLimit
{
    /** Below this, only what an editor asks for is still read. */
    private const int RESERVE = 10;
    /** When Brevo refuses and does not say for how long. */
    private const int UNKNOWN_WAIT = 60;

    public function __construct(
        private FrontendInterface $cache,
        private string $siteIdentifier,
    ) {}

    /** @return int seconds until the limit starts anew, 0 when Brevo did not say */
    public function note(string $path, ResponseInterface $response): int
    {
        $reset = Cast::int($response->getHeaderLine('x-sib-ratelimit-reset'));
        // A span of seconds. Should it ever be a moment, it is far above any span.
        $seconds = max(0, $reset > 1_000_000_000 ? $reset - time() : $reset);
        $remaining = $response->getHeaderLine('x-sib-ratelimit-remaining');
        if ($response->getStatusCode() === 429) {
            $seconds = $seconds ?: (Cast::int($response->getHeaderLine('retry-after')) ?: self::UNKNOWN_WAIT);
            $remaining = '0';
        }
        if ($seconds > 0 && $remaining !== '') {
            $this->cache->set($this->key($path), ['remaining' => Cast::int($remaining), 'until' => time() + $seconds], [], $seconds);
        }

        return $seconds;
    }

    /**
     * Seconds to wait before a call, 0 when it may go out.
     *
     * @param bool $asked an editor pressed "Reload"; otherwise the last calls are kept for the hand-over
     */
    public function wait(string $path, bool $asked): int
    {
        $entry = Cast::map($this->cache->get($this->key($path)));
        $wait = Cast::int($entry['until'] ?? 0) - time();

        return $wait > 0 && Cast::int($entry['remaining'] ?? 0) < ($asked ? 1 : self::RESERVE) ? $wait : 0;
    }

    private function key(string $path): string
    {
        return 'limit-' . (str_starts_with($path, '/contacts') ? 'contacts-' : 'general-') . sha1($this->siteIdentifier);
    }
}
