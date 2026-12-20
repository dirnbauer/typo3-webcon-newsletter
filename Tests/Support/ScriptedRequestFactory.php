<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Tests\Support;

use GuzzleHttp\Exception\RequestException;
use GuzzleHttp\Psr7\Request;
use Psr\Http\Message\ResponseInterface;
use TYPO3\CMS\Core\Http\JsonResponse;
use TYPO3\CMS\Core\Http\RequestFactory;
use TYPO3\CMS\Core\Http\Response;
use TYPO3\CMS\Core\Http\Uri;

/**
 * Answers requests from a list and writes down what was asked. A request beyond the list fails the
 * test: nothing reaches the network.
 */
final readonly class ScriptedRequestFactory extends RequestFactory
{
    /** @var \ArrayObject<int, array{method: string, path: string, query: array<array-key, mixed>, body: mixed, options: array<array-key, mixed>}> */
    public \ArrayObject $requests;

    /** @var \ArrayObject<int, ResponseInterface|\Throwable> */
    private \ArrayObject $answers;

    public function __construct()
    {
        $this->requests = new \ArrayObject();
        $this->answers = new \ArrayObject();
    }

    /**
     * @param array<array-key, mixed>|null $body
     * @param array<string, string> $headers
     */
    public function answer(int $status, ?array $body = null, array $headers = []): self
    {
        $this->answers->append($body === null ? new Response('php://temp', $status, $headers) : new JsonResponse($body, $status, $headers));

        return $this;
    }

    public function bytes(string $bytes): self
    {
        $response = new Response();
        $response->getBody()->write($bytes);
        $this->answers->append($response);

        return $this;
    }

    public function fail(\Throwable $error): self
    {
        $this->answers->append($error);

        return $this;
    }

    public function failWith(string $message): self
    {
        return $this->fail(new RequestException($message, new Request('GET', 'https://api.example/')));
    }

    /**
     * @param array<array-key, mixed> $options
     */
    public function request(string $uri, string $method = 'GET', array $options = [], ?string $context = null): ResponseInterface
    {
        $target = new Uri($uri);
        parse_str($target->getQuery(), $query);
        $this->requests->append([
            'method' => $method,
            'path' => $target->getPath(),
            'query' => $query,
            'body' => $options['json'] ?? null,
            'options' => $options,
        ]);
        $position = $this->requests->count() - 1;
        $answer = $this->answers[$position] ?? null;
        if ($answer === null) {
            throw new \LogicException(sprintf('No answer for request %d: %s %s', $position + 1, $method, $target->getPath()), 1766180198);
        }
        if ($answer instanceof \Throwable) {
            throw $answer;
        }

        return $answer;
    }

    /** @return list<string> "POST /v3/emailCampaigns" */
    public function calls(): array
    {
        $calls = [];
        foreach ($this->requests as $request) {
            $calls[] = $request['method'] . ' ' . $request['path'];
        }

        return $calls;
    }
}
