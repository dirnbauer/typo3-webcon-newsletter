<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Signup;

use Webconsulting\WebconNewsletter\Domain\Enum\TransportErrorKind;
use Webconsulting\WebconNewsletter\Domain\ErrorCode;
use Webconsulting\WebconNewsletter\Domain\Exception\TransportException;

/** Which error code of the sign-up an answer of Brevo stands for. */
readonly class ErrorClassifier
{
    /** Brevo knows the contact already: no error, and nothing more to send. */
    public function isAlreadyKnown(TransportException $error): bool
    {
        return $error->kind === TransportErrorKind::InvalidRequest && $error->brevoCode === 'duplicate_parameter';
    }

    public function classify(TransportException $error): ErrorCode
    {
        return match ($error->kind) {
            TransportErrorKind::Unreachable => ErrorCode::Unreachable,
            TransportErrorKind::Timeout => ErrorCode::Timeout,
            TransportErrorKind::RateLimited => ErrorCode::BrevoRateLimit,
            TransportErrorKind::ServerError, TransportErrorKind::UnexpectedAnswer => ErrorCode::BrevoServerError,
            TransportErrorKind::KeyRefused => ErrorCode::KeyMissingOrRefused,
            TransportErrorKind::Forbidden => ErrorCode::AccountNotReady,
            TransportErrorKind::NoCredits, TransportErrorKind::NotInPlan => ErrorCode::PlanOrCredits,
            TransportErrorKind::InvalidRequest, TransportErrorKind::NotFound => self::byMessage($error),
        };
    }

    /** Brevo names the field only in the text of its message. */
    private static function byMessage(TransportException $error): ErrorCode
    {
        if (in_array($error->brevoCode, ['account_under_validation', 'permission_denied'], true)) {
            return ErrorCode::AccountNotReady;
        }
        $isField = in_array($error->brevoCode, ['invalid_parameter', 'missing_parameter', 'out_of_range', 'document_not_found'], true);

        return match (true) {
            !$isField => ErrorCode::RequestRefused,
            preg_match('/template/i', $error->brevoMessage) === 1 => ErrorCode::TemplateMissing,
            preg_match('/list/i', $error->brevoMessage) === 1 => ErrorCode::ListMissing,
            preg_match('/sender/i', $error->brevoMessage) === 1 => ErrorCode::AccountNotReady,
            $error->kind === TransportErrorKind::InvalidRequest && preg_match('/e-?mail|\(address\)/i', $error->brevoMessage) === 1 => ErrorCode::AddressRefused,
            default => ErrorCode::RequestRefused,
        };
    }
}
