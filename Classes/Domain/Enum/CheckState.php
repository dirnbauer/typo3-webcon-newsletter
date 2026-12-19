<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Domain\Enum;

enum CheckState: string
{
    case Passed = 'passed';
    case Warning = 'warning';
    case Blocking = 'blocking';

    public function label(): string
    {
        return 'webcon_newsletter.domain:check.' . $this->value;
    }
}
