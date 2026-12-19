<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Domain\Enum;

/** Why a record found by a source is not part of the issue. */
enum LeftOutReason: string
{
    case Hidden = 'hidden';
    case NotPublished = 'not_published';
    case AccessRestricted = 'access_restricted';
    case NoTranslation = 'no_translation';
    case NotAContentPage = 'not_a_content_page';
    case NoPublicUrl = 'no_public_url';
    case NoDetailPage = 'no_detail_page';
    case Duplicate = 'duplicate';

    public function label(): string
    {
        return 'webcon_newsletter.domain:leftOut.' . $this->value;
    }
}
