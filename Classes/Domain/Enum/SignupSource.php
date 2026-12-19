<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Domain\Enum;

/** Which form a sign-up or a withdrawal came from. */
enum SignupSource: string
{
    case Powermail = 'powermail';
    case FemanagerRegistration = 'femanager-registration';
    case FemanagerProfile = 'femanager-profile';
    case Form = 'form';
}
