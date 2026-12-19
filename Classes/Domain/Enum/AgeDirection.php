<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Domain\Enum;

enum AgeDirection: string
{
    case Newer = 'newer';
    case Older = 'older';
}
