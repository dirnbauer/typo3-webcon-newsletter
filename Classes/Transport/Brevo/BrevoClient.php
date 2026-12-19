<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Transport\Brevo;

use GuzzleHttp\Exception\GuzzleException;
use Psr\Http\Message\ResponseInterface;
use TYPO3\CMS\Core\Http\RequestFactory;
use Webconsulting\WebconNewsletter\Configuration\Secret;
use Webconsulting\WebconNewsletter\Domain\Enum\TransportErrorKind;
use Webconsulting\WebconNewsletter\Domain\Exception\TransportException;
use Webconsulting\WebconNewsletter\Support\Cast;

/** One request to Brevo's API v3. Nothing is ever repeated here. */
final readonly class BrevoClient
{
    private const string BASE = 'https://api.brevo.com/v3';
    private const int TIMEOUT = 15;
    private const int CONNECT_TIMEOUT = 5;

    public function __construct(
        private RequestFactory $requestFactory,
        private Secret $key,
        private RateLimit $rateLimit,
    ) {}

    /**
     * @param string $call name for logs and messages
     * @param string $path below /v3
     * @param array<string, mixed>|null $body
     * @param array<string, int|string> $query
     *
     * @return array<string, mixed> empty for an answer without a body
     *
     * @throws TransportException
     */
    public function request(string $call, string $method, string $path, ?array $body = null, array $query = [], int $timeout = self::TIMEOUT): array
    {
        $response = $this->send($call, $method, $path, $body, $query, $timeout);
        $content = (string)$response->getBody();
        if ($response->getStatusCode() === 204 || $content === '') {
            return [];
        }
        $data = json_decode($content, true);
        if (!is_array($data)) {
            throw new TransportException(TransportErrorKind::UnexpectedAnswer, $call, $response->getStatusCode());
        }

        return Cast::map($data);
    }

    /**
     * The answer itself, whatever it says, for a call whose errors carry data.
     *
     * @param array<string, mixed>|null $body
     * @param array<string, int|string> $query
     * @param list<int> $accepted statuses that are answers although they are errors
     *
     * @throws TransportException
     */
    public function send(string $call, string $method, string $path, ?array $body = null, array $query = [], int $timeout = self::TIMEOUT, array $accepted = []): ResponseInterface
    {
        $options = [
            'headers' => ['api-key' => $this->key->reveal(), 'accept' => 'application/json'],
            'timeout' => $timeout,
            'connect_timeout' => min($timeout, self::CONNECT_TIMEOUT),
            'http_errors' => false,
            // The key goes to Brevo and nowhere else.
            'allow_redirects' => false,
        ];
        if ($body !== null) {
            $options['json'] = $body;
        }
        $uri = self::BASE . $path . ($query === [] ? '' : '?' . http_build_query($query, '', '&', PHP_QUERY_RFC3986));
        try {
            $response = $this->requestFactory->request($uri, $method, $options);
        } catch (GuzzleException $error) {
            throw ErrorMapper::fromThrowable($call, $error);
        }
        $retryAfter = $this->rateLimit->note($path, $response);
        $status = $response->getStatusCode();
        if (($status < 200 || $status > 299) && !in_array($status, $accepted, true)) {
            throw ErrorMapper::fromResponse($call, $response, $retryAfter);
        }

        return $response;
    }
}
