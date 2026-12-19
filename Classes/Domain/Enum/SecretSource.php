<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Domain\Enum;

enum SecretSource: string
{
    case Vault = 'vault';
    case Environment = 'environment';
    case None = 'none';

    public function label(): string
    {
        return 'webcon_newsletter.domain:secret.' . $this->value;
    }
}
