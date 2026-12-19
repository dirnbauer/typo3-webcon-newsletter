<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Domain\Enum;

/** Where the text of an item comes from. */
enum TextSource: string
{
    case None = '';
    case Abstract = 'abstract';
    case Description = 'description';
    case Teaser = 'teaser';
    case Excerpt = 'excerpt';
    case Ai = 'ai';
    case Manual = 'manual';

    public function label(): string
    {
        return 'webcon_newsletter.domain:textSource.' . ($this === self::None ? 'none' : $this->value);
    }
}
