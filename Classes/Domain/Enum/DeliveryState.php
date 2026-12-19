<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Domain\Enum;

/** The state of the call to Brevo for one consent record. */
enum DeliveryState: string
{
    case None = '';
    case Sent = 'sent';
    case Queued = 'queued';
    case GaveUp = 'gave-up';
}
