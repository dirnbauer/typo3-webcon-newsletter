<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Domain\Enum;

/** What went wrong in a call to Brevo, independent of the call. */
enum TransportErrorKind: string
{
    /** 400: a field is missing or not accepted. */
    case InvalidRequest = 'invalid_request';
    /** 401 */
    case KeyRefused = 'key_refused';
    /** 403 */
    case Forbidden = 'forbidden';
    /** 402, or 400 with "not_enough_credits" */
    case NoCredits = 'no_credits';
    /** 404 */
    case NotFound = 'not_found';
    /** 405 */
    case NotInPlan = 'not_in_plan';
    /** 429 */
    case RateLimited = 'rate_limited';
    /** 425 and 5xx */
    case ServerError = 'server_error';
    /** The request may have arrived, the answer did not. */
    case Timeout = 'timeout';
    /** No connection: the request did not arrive. */
    case Unreachable = 'unreachable';
    /** Brevo answered with something that cannot be read. */
    case UnexpectedAnswer = 'unexpected_answer';

    /** Nobody can know whether the request took effect. */
    public function isUncertain(): bool
    {
        return in_array($this, [self::Timeout, self::ServerError, self::UnexpectedAnswer], true);
    }

    public function label(): string
    {
        return 'webcon_newsletter.domain:transportError.' . $this->value;
    }
}
