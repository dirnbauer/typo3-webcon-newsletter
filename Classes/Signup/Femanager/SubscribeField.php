<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Signup\Femanager;

use In2code\Femanager\Domain\Model\User;
use Symfony\Component\DependencyInjection\Attribute\Exclude;

/** The checkbox in the user model, which may be a project's own class. */
#[Exclude]
final class SubscribeField
{
    public const string PROPERTY = 'txWebconnewsletterSubscribe';

    public static function isTicked(User $user): bool
    {
        return $user->_hasProperty(self::PROPERTY) && $user->_getProperty(self::PROPERTY) === true;
    }

    /** As the form showed it. */
    public static function wasTicked(User $user): bool
    {
        return $user->_hasProperty(self::PROPERTY) && $user->_getCleanProperty(self::PROPERTY) === true;
    }

    /** Without marking the user as changed: the column is written where this is called. */
    public static function correct(User $user, bool $isTicked): void
    {
        if ($user->_hasProperty(self::PROPERTY)) {
            $user->_setProperty(self::PROPERTY, $isTicked);
            $user->_memorizeCleanState(self::PROPERTY);
        }
    }
}
