<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Domain\Exception;

use Webconsulting\WebconNewsletter\Domain\Enum\TransportErrorKind;
use Webconsulting\WebconNewsletter\Support\Cast;

/**
 * A call to Brevo failed. Never carries the key, the request or the whole answer: only the status,
 * Brevo's "code" and "message" and the name of the call.
 */
final class TransportException extends NewsletterException
{
    /**
     * @param string $call name of the call, such as "createCampaign"
     * @param int $status HTTP status, 0 without an answer
     * @param string $brevoCode Brevo's error code, such as "invalid_parameter"
     * @param string $brevoMessage Brevo's message, cleaned of addresses and keys
     * @param int $retryAfter seconds until Brevo allows the next request, 0 when it did not say
     */
    public function __construct(
        public readonly TransportErrorKind $kind,
        public readonly string $call,
        public readonly int $status = 0,
        public readonly string $brevoCode = '',
        public readonly string $brevoMessage = '',
        public readonly int $retryAfter = 0,
    ) {
        parent::__construct(
            sprintf('Brevo call "%s" failed: %s (HTTP %d, code "%s")', $call, $kind->value, $status, $brevoCode),
            1766180104,
            $kind->label(),
            ['message' => $brevoMessage, 'seconds' => $retryAfter],
        );
    }

    /**
     * What the log may keep.
     *
     * @return array<string, int|string>
     */
    public function toLog(): array
    {
        return ['call' => $this->call, 'kind' => $this->kind->value, 'status' => $this->status, 'code' => $this->brevoCode, 'message' => $this->brevoMessage];
    }

    /**
     * The error again from what the log or Issue::$lastError kept, for label() and arguments().
     *
     * @param array<string, mixed> $data
     */
    public static function fromLog(array $data): ?self
    {
        $kind = TransportErrorKind::tryFrom(Cast::string($data['kind'] ?? ''));

        return $kind === null ? null : new self($kind, Cast::string($data['call'] ?? ''), Cast::int($data['status'] ?? 0), Cast::string($data['code'] ?? ''), Cast::string($data['message'] ?? ''));
    }
}
