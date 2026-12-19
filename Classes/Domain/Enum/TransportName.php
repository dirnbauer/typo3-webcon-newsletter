<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Domain\Enum;

enum TransportName: string
{
    case DryRun = 'dryrun';
    case Brevo = 'brevo';

    public function label(): string
    {
        return 'webcon_newsletter.domain:transport.' . $this->value;
    }
}
