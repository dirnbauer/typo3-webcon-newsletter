<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Domain\Enum;

/**
 * What became of a request. For logs and the backend only: a form must not let the visitor see the
 * difference between the outcomes that answer with the same status page (the privacy rule).
 */
enum SubscriptionOutcome: string
{
    case Accepted = 'accepted';
    /** Brevo did not answer. The consent record waits, RetryTask sends it. */
    case Queued = 'queued';
    case AlreadySubscribed = 'already_subscribed';
    /** The same address within ten minutes, or the address is blocked or left the list before. */
    case Suppressed = 'suppressed';
    case InvalidInput = 'invalid_input';
    case ConsentMissing = 'consent_missing';
    case ConfigurationError = 'configuration_error';
    case Withdrawn = 'withdrawn';
}
