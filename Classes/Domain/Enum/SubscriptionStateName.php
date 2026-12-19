<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Domain\Enum;

enum SubscriptionStateName: string
{
    case NotSubscribed = 'not_subscribed';
    case Pending = 'pending';
    case Subscribed = 'subscribed';
    case Unsubscribed = 'unsubscribed';
    case Blocked = 'blocked';
    /** Brevo did not answer. */
    case Unknown = 'unknown';
}
