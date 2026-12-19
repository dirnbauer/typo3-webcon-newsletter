<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Domain\Enum;

enum TrackingConsent: string
{
    case Yes = 'yes';
    case No = 'no';
    case NotAsked = 'not_asked';
}
