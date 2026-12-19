<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Domain\Exception;

use Webconsulting\WebconNewsletter\Domain\Enum\TransportErrorKind;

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
}
