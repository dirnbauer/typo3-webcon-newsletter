<?php

declare(strict_types=1);

use In2code\Femanager\Domain\Model\User;
use Webconsulting\WebconNewsletter\Domain\Model\FemanagerUser;

// The columns come from the mapping of femanager's own class.
return class_exists(User::class) ? [FemanagerUser::class => ['tableName' => 'fe_users']] : [];
