<?php

declare(strict_types=1);

/*
 * A process record: written by the newsletter's own classes only, so every column is read-only and the
 * table stays out of the record list. Not workspace-aware, because what it describes happens outside
 * TYPO3. The table exists in TCA for its permissions.
 */
return [
    'ctrl' => [
        'title' => 'webcon_newsletter.db:tx_webconnewsletter_log',
        'label' => 'action',
        'crdate' => 'crdate',
        'tstamp' => 'tstamp',
        'default_sortby' => 'uid DESC',
        'hideTable' => true,
        'versioningWS' => false,
        'iconfile' => 'EXT:webcon_newsletter/Resources/Public/Icons/log.svg',
    ],
    'types' => [
        '0' => ['showitem' => 'issue, be_user, action, detail'],
    ],
    'columns' => [
        'issue' => ['label' => 'webcon_newsletter.db:tx_webconnewsletter_log.issue', 'config' => ['type' => 'number', 'readOnly' => true]],
        'be_user' => ['label' => 'webcon_newsletter.db:tx_webconnewsletter_log.be_user', 'config' => ['type' => 'number', 'readOnly' => true]],
        'action' => ['label' => 'webcon_newsletter.db:tx_webconnewsletter_log.action', 'config' => ['type' => 'input', 'readOnly' => true]],
        'detail' => ['label' => 'webcon_newsletter.db:tx_webconnewsletter_log.detail', 'config' => ['type' => 'json', 'readOnly' => true]],
    ],
];
