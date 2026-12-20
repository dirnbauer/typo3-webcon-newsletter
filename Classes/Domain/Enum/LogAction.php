<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Domain\Enum;

enum LogAction: string
{
    case Created = 'created';
    case Collected = 'collected';
    case AiSuggested = 'ai_suggested';
    case AiAccepted = 'ai_accepted';
    case AiImageAccepted = 'ai_image_accepted';
    case ConsentConfirmed = 'consent_confirmed';
    case Approved = 'approved';
    case ApprovalWithdrawn = 'approval_withdrawn';
    case TestSent = 'test_sent';
    case HandedOver = 'handed_over';
    case Scheduled = 'scheduled';
    case Cancelled = 'cancelled';
    case Sent = 'sent';
    case Error = 'error';
    /** The dry run keeps the payload it would have sent (without the HTML). */
    case DryRun = 'dry_run';
    /** A change of state that has no action of its own, such as "handing over". */
    case StateChanged = 'state_changed';

    public function label(): string
    {
        return 'webcon_newsletter.domain:log.' . $this->value;
    }
}
