<?php

declare(strict_types=1);

use TYPO3\CMS\Core\Utility\ExtensionManagementUtility;

defined('TYPO3') or die();

if (ExtensionManagementUtility::isLoaded('femanager')) {
    // Read-only: a tick by an editor would be a consent that nobody gave.
    ExtensionManagementUtility::addTCAcolumns('fe_users', [
        'tx_webconnewsletter_subscribe' => [
            'label' => 'webcon_newsletter.femanager:db.subscribe',
            'description' => 'webcon_newsletter.femanager:db.subscribe.description',
            'config' => [
                'type' => 'check',
                'renderType' => 'checkboxToggle',
                'default' => 0,
                'readOnly' => true,
            ],
        ],
    ]);
    ExtensionManagementUtility::addToAllTCAtypes('fe_users', 'tx_webconnewsletter_subscribe', '', 'after:email');
}
