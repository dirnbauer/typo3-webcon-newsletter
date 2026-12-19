<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Transport\Brevo;

use GuzzleHttp\Exception\ConnectException;
use Psr\Http\Message\ResponseInterface;
use Webconsulting\WebconNewsletter\Domain\Enum\TransportErrorKind;
use Webconsulting\WebconNewsletter\Domain\Exception\TransportException;
use Webconsulting\WebconNewsletter\Support\Cast;

/** Turns an answer, or the lack of one, into an exception that holds no key and no address. */
final class ErrorMapper
{
    /** cURL: proxy or host not resolved, no connection, TLS handshake failed. Nothing was sent. */
    private const array NOT_SENT = [5, 6, 7, 35, 60];
    private const int MESSAGE_LENGTH = 300;

    public static function fromResponse(string $call, ResponseInterface $response, int $retryAfter = 0): TransportException
    {
        $status = $response->getStatusCode();
        $body = Cast::map(json_decode((string)$response->getBody(), true));
        $code = self::clean(Cast::string($body['code'] ?? ''));
        $kind = match (true) {
            $status === 402, $code === 'not_enough_credits' => TransportErrorKind::NoCredits,
            $status === 401 => TransportErrorKind::KeyRefused,
            $status === 403 => TransportErrorKind::Forbidden,
            $status === 404 => TransportErrorKind::NotFound,
            $status === 405 => TransportErrorKind::NotInPlan,
            $status === 429 => TransportErrorKind::RateLimited,
            $status === 425, $status >= 500 => TransportErrorKind::ServerError,
            $status >= 400 => TransportErrorKind::InvalidRequest,
            default => TransportErrorKind::UnexpectedAnswer,
        };

        return new TransportException($kind, $call, $status, $code, self::clean(Cast::string($body['message'] ?? '')), $status === 429 ? $retryAfter : 0);
    }

    /**
     * The message of the error is dropped: Guzzle puts the URL into it, which can hold an address.
     * The error is not chained either, because it holds the request with the key.
     */
    public static function fromThrowable(string $call, \Throwable $error): TransportException
    {
        return new TransportException(self::wasNotSent($error) ? TransportErrorKind::Unreachable : TransportErrorKind::Timeout, $call);
    }

    private static function wasNotSent(\Throwable $error): bool
    {
        if (!$error instanceof ConnectException) {
            return false;
        }
        // Guzzle 8 throws it only when no connection was made, Guzzle 7 also when the answer stayed away.
        $context = [$error, 'getHandlerContext'];

        return !is_callable($context) || in_array(Cast::int(Cast::map($context())['errno'] ?? 0), self::NOT_SENT, true);
    }

    private static function clean(string $text): string
    {
        $text = (string)preg_replace(['/xkeysib-[\w-]+/i', '/[^\s@"\'<>(),:;]+@[^\s@"\'<>(),:;]+/u'], ['(key)', '(address)'], $text);

        return mb_substr(trim($text), 0, self::MESSAGE_LENGTH);
    }
}
