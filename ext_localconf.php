<?php

declare(strict_types=1);

use TYPO3\CMS\Core\Cache\Frontend\VariableFrontend;

defined('TYPO3') or die();

// What Brevo answered about the account, senders, lists and segments. Kept for a day, because an
// old answer with its age is better than none when Brevo cannot be reached; after ten minutes it is
// read again (Transport\AccountDirectory).
$GLOBALS['TYPO3_CONF_VARS']['SYS']['caching']['cacheConfigurations']['webcon_newsletter'] ??= [
    'frontend' => VariableFrontend::class,
    'options' => ['defaultLifetime' => 86400],
    'groups' => ['system'],
];

$GLOBALS['TYPO3_CONF_VARS']['BE']['customPermOptions']['webcon_newsletter'] = [
    'header' => 'webcon_newsletter.modules:permissions.header',
    'items' => [
        'approve' => ['webcon_newsletter.modules:permissions.approve', 'webcon-newsletter-issue', 'webcon_newsletter.modules:permissions.approve.description'],
        'handover' => ['webcon_newsletter.modules:permissions.handover', 'webcon-newsletter-issue', 'webcon_newsletter.modules:permissions.handover.description'],
        'masterdata' => ['webcon_newsletter.modules:permissions.masterdata', 'webcon-newsletter-masterdata', 'webcon_newsletter.modules:permissions.masterdata.description'],
        'clienttests' => ['webcon_newsletter.modules:permissions.clienttests', 'webcon-newsletter-clienttests', 'webcon_newsletter.modules:permissions.clienttests.description'],
    ],
];
