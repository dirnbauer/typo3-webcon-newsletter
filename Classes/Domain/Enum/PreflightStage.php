<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Domain\Enum;

enum PreflightStage: string
{
    /** Step 6 of the wizard, and before the approval. */
    case Checks = 'checks';
    /** Immediately before the call to Brevo: the approved hash must match. */
    case Handover = 'handover';
}
