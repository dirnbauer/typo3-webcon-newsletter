<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Domain\Enum;

enum AiState: string
{
    case None = 'none';
    case Draft = 'draft';
    case Accepted = 'accepted';
    case Discarded = 'discarded';
}
