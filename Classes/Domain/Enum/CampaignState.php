<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Domain\Enum;

/** The state of a campaign as Brevo names it. */
enum CampaignState: string
{
    case Draft = 'draft';
    case Queued = 'queued';
    case InProcess = 'in_process';
    case InReview = 'inReview';
    case Sent = 'sent';
    case Suspended = 'suspended';
    case Archived = 'archive';
    case Replicate = 'replicate';
    case Unknown = '';
}
