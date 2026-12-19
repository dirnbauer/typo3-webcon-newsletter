<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Domain\Enum;

enum ConsentState: string
{
    case Requested = 'requested';
    case Confirmed = 'confirmed';
    case Withdrawn = 'withdrawn';
    case Expired = 'expired';
    case Suppressed = 'suppressed';
    case Failed = 'failed';
}
