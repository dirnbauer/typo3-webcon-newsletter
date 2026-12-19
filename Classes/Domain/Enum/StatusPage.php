<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Domain\Enum;

/** The seven pages a sign-up can end on. The value is the key in "newsletter.signup.pages.*". */
enum StatusPage: string
{
    case Pending = 'pending';
    case Confirmed = 'confirmed';
    case Already = 'already';
    case Expired = 'expired';
    case Unsubscribed = 'unsubscribed';
    case Preferences = 'preferences';
    case Error = 'error';

    public function slug(): string
    {
        return '/newsletter/' . match ($this) {
            self::Pending => 'check-your-inbox',
            self::Confirmed => 'confirmed',
            self::Already => 'already-subscribed',
            self::Expired => 'link-expired',
            self::Unsubscribed => 'unsubscribed',
            self::Preferences => 'preferences',
            self::Error => 'error',
        };
    }
}
