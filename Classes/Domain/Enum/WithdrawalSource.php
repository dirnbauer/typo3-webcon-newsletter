<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Domain\Enum;

enum WithdrawalSource: string
{
    case Profile = 'profile';
    case AccountDeleted = 'account-deleted';
    case Editor = 'editor';
    /** Seen in Brevo, through SubscriptionServiceInterface::state(). */
    case Brevo = 'brevo';
}
