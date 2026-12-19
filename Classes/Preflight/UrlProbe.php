<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Preflight;

use GuzzleHttp\Exception\GuzzleException;
use Psr\Http\Message\ResponseInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use TYPO3\CMS\Core\Cache\Frontend\FrontendInterface;
use TYPO3\CMS\Core\Http\RequestFactory;
use Webconsulting\WebconNewsletter\Domain\Dto\ProbeResult;
use Webconsulting\WebconNewsletter\Support\Cast;

/**
 * Asks whether an address answers. A good answer counts for ten minutes, because the same checks run
 * in step 6, before the approval and before the hand-over.
 */
class UrlProbe
{
    private const int TIMEOUT = 5;
    /** All addresses of one request together. Beyond it the rest counts as "no answer". */
    private const float BUDGET = 40.0;
    private const int KEPT = 600;

    /** @var array<string, ProbeResult|null> */
    private array $asked = [];
    private float $spent = 0.0;

    public function __construct(
        private readonly RequestFactory $requestFactory,
        #[Autowire(service: 'cache.webcon_newsletter')]
        private readonly FrontendInterface $cache,
    ) {}

    /** @return ProbeResult|null null: no answer in time */
    public function probe(string $url): ?ProbeResult
    {
        $url = explode('#', $url, 2)[0];
        if (array_key_exists($url, $this->asked)) {
            return $this->asked[$url];
        }
        $key = 'probe-' . sha1($url);
        $known = Cast::map($this->cache->get($key));
        if ($known !== []) {
            return $this->asked[$url] = new ProbeResult(Cast::int($known['status'] ?? 0), Cast::string($known['type'] ?? ''), Cast::int($known['length'] ?? 0));
        }
        $result = $this->ask($url);
        if ($result !== null && $result->status < 400) {
            $this->cache->set($key, ['status' => $result->status, 'type' => $result->contentType, 'length' => $result->length], [], self::KEPT);
        }

        return $this->asked[$url] = $result;
    }

    private function ask(string $url): ?ProbeResult
    {
        $result = $this->request('HEAD', $url);

        // Some servers refuse HEAD and answer GET.
        return $result !== null && $result->status >= 400 ? $this->request('GET', $url) : $result;
    }

    private function request(string $method, string $url): ?ProbeResult
    {
        if ($this->spent >= self::BUDGET) {
            return null;
        }
        $start = microtime(true);
        try {
            $response = $this->requestFactory->request($url, $method, [
                'timeout' => self::TIMEOUT,
                'connect_timeout' => self::TIMEOUT,
                'http_errors' => false,
                'allow_redirects' => ['max' => 5],
                'stream' => $method === 'GET',
                'headers' => ['User-Agent' => 'TYPO3 newsletter link check'],
            ]);

            return self::result($response);
        } catch (GuzzleException) {
            return null;
        } finally {
            $this->spent += microtime(true) - $start;
        }
    }

    private static function result(ResponseInterface $response): ProbeResult
    {
        return new ProbeResult(
            $response->getStatusCode(),
            strtolower(trim(explode(';', $response->getHeaderLine('content-type'), 2)[0])),
            max(0, Cast::int($response->getHeaderLine('content-length'))),
        );
    }
}
