<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Legal;

/** Whose rules the footer and the checks follow. Several can apply at once. */
enum LawProfile: string
{
    case Germany = 'de';
    case Austria = 'at';
    case Switzerland = 'ch';

    public function label(): string
    {
        return 'webcon_newsletter.domain:law.' . $this->value;
    }
}
