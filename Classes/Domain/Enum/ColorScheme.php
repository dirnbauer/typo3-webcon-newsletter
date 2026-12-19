<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Domain\Enum;

enum ColorScheme: string
{
    case LightDark = 'light-dark';
    case LightOnly = 'light-only';
}
