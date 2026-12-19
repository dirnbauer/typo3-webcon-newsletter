<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Domain\Enum;

enum TrackingDecision: string
{
    /** Blocks the hand-over. */
    case Undecided = 'undecided';
    case Off = 'off';
    case Consent = 'consent';
}
