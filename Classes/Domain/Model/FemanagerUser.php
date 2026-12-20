<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Domain\Model;

use In2code\Femanager\Domain\Model\User;

/** The user of femanager with the newsletter checkbox. Registered in ext_localconf.php. */
class FemanagerUser extends User
{
    use NewsletterFieldTrait;
}
