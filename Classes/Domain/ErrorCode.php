<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Domain;

use Psr\Log\LogLevel;
use Webconsulting\WebconNewsletter\Domain\Enum\ErrorClass;
use Webconsulting\WebconNewsletter\Domain\Enum\StatusPage;

/**
 * Every way a sign-up or a withdrawal can fail, with its class, its retry rule and its log level.
 */
enum ErrorCode: string
{
    /** Minutes after the first failure at which a queued request is sent again. After the last: give up. */
    public const array RETRY_MINUTES = [1, 5, 30, 120, 720];

    case AddressInvalid = 'NL-1001';
    case AddressRefused = 'NL-1002';
    case ConsentMissing = 'NL-2001';
    case Unreachable = 'NL-3001';
    case Timeout = 'NL-3002';
    case BrevoRateLimit = 'NL-3003';
    case BrevoServerError = 'NL-3004';
    case TooManyAttempts = 'NL-3005';
    case Blocked = 'NL-4001';
    case UnsubscribedEarlier = 'NL-4002';
    case KeyMissingOrRefused = 'NL-5001';
    case TemplateMissing = 'NL-5002';
    case ListMissing = 'NL-5003';
    case AccountNotReady = 'NL-5004';
    case PlanOrCredits = 'NL-5005';
    case RequestRefused = 'NL-5006';

    public function errorClass(): ErrorClass
    {
        return ErrorClass::from((int)$this->value[3]);
    }

    /** Sent again by itself: temporary errors, but not the attempts one client made too many. */
    public function isRetried(): bool
    {
        return $this->errorClass() === ErrorClass::Temporary && $this !== self::TooManyAttempts;
    }

    /** PSR-3 level, or null when nothing is logged. Giving up on a temporary error is logged as an error. */
    public function logLevel(bool $gaveUp = false): ?string
    {
        return match ($this->errorClass()) {
            ErrorClass::InputInvalid, ErrorClass::ConsentMissing => null,
            ErrorClass::Temporary => $gaveUp ? LogLevel::ERROR : LogLevel::WARNING,
            ErrorClass::Blocked => LogLevel::NOTICE,
            ErrorClass::Configuration => LogLevel::ERROR,
        };
    }

    /** The page the visitor is sent to. Null: the message is shown at the field of the form. */
    public function statusPage(): ?StatusPage
    {
        return match ($this->errorClass()) {
            ErrorClass::InputInvalid, ErrorClass::ConsentMissing => null,
            ErrorClass::Temporary, ErrorClass::Blocked => StatusPage::Pending,
            ErrorClass::Configuration => StatusPage::Error,
        };
    }

    /** Label of the text for the visitor, in signup.xlf (package 11). */
    public function visitorLabel(): string
    {
        return 'webcon_newsletter.signup:error.' . $this->value . '.visitor';
    }

    /** Label of the text for the editor, in signup.xlf (package 11). */
    public function editorLabel(): string
    {
        return 'webcon_newsletter.signup:error.' . $this->value . '.editor';
    }
}
