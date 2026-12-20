<?php

declare(strict_types=1);

/*
 * A process record: written by the newsletter's own classes only, so every column is read-only and the
 * table stays out of the record list. Not workspace-aware, because what it describes happens outside
 * TYPO3. The table exists in TCA for its permissions.
 */
return [
    'ctrl' => [
        'title' => 'webcon_newsletter.db:tx_webconnewsletter_consent',
        'label' => 'email',
        'crdate' => 'crdate',
        'tstamp' => 'tstamp',
        'default_sortby' => 'uid DESC',
        'hideTable' => true,
        'versioningWS' => false,
        'iconfile' => 'EXT:webcon_newsletter/Resources/Public/Icons/consent.svg',
    ],
    'types' => [
        '0' => ['showitem' => 'site_identifier, email, list_ids, source, source_reference, page_uid, sys_language_uid, fe_user, consent_text, consent_text_hash, attributes, tracking_consent, ip_address, requested_at, confirm_token_hash, confirmed_at, verified_at, withdrawn_at, withdrawal_source, state, delivery, attempts, next_attempt_at, error_code'],
    ],
    'columns' => [
        'site_identifier' => ['label' => 'webcon_newsletter.db:tx_webconnewsletter_consent.site_identifier', 'config' => ['type' => 'input', 'readOnly' => true]],
        'email' => ['label' => 'webcon_newsletter.db:tx_webconnewsletter_consent.email', 'config' => ['type' => 'input', 'readOnly' => true]],
        'list_ids' => ['label' => 'webcon_newsletter.db:tx_webconnewsletter_consent.list_ids', 'config' => ['type' => 'json', 'readOnly' => true]],
        'source' => ['label' => 'webcon_newsletter.db:tx_webconnewsletter_consent.source', 'config' => ['type' => 'input', 'readOnly' => true]],
        'source_reference' => ['label' => 'webcon_newsletter.db:tx_webconnewsletter_consent.source_reference', 'config' => ['type' => 'input', 'readOnly' => true]],
        'page_uid' => ['label' => 'webcon_newsletter.db:tx_webconnewsletter_consent.page_uid', 'config' => ['type' => 'number', 'readOnly' => true]],
        'sys_language_uid' => ['label' => 'webcon_newsletter.db:tx_webconnewsletter_consent.sys_language_uid', 'config' => ['type' => 'number', 'readOnly' => true]],
        'fe_user' => ['label' => 'webcon_newsletter.db:tx_webconnewsletter_consent.fe_user', 'config' => ['type' => 'number', 'readOnly' => true]],
        'consent_text' => ['label' => 'webcon_newsletter.db:tx_webconnewsletter_consent.consent_text', 'config' => ['type' => 'text', 'rows' => 5, 'readOnly' => true]],
        'consent_text_hash' => ['label' => 'webcon_newsletter.db:tx_webconnewsletter_consent.consent_text_hash', 'config' => ['type' => 'input', 'readOnly' => true]],
        'attributes' => ['label' => 'webcon_newsletter.db:tx_webconnewsletter_consent.attributes', 'config' => ['type' => 'json', 'readOnly' => true]],
        'tracking_consent' => ['label' => 'webcon_newsletter.db:tx_webconnewsletter_consent.tracking_consent', 'config' => ['type' => 'input', 'readOnly' => true]],
        'ip_address' => ['label' => 'webcon_newsletter.db:tx_webconnewsletter_consent.ip_address', 'config' => ['type' => 'input', 'readOnly' => true]],
        'requested_at' => ['label' => 'webcon_newsletter.db:tx_webconnewsletter_consent.requested_at', 'config' => ['type' => 'datetime', 'readOnly' => true]],
        'confirm_token_hash' => ['label' => 'webcon_newsletter.db:tx_webconnewsletter_consent.confirm_token_hash', 'config' => ['type' => 'input', 'readOnly' => true]],
        'confirmed_at' => ['label' => 'webcon_newsletter.db:tx_webconnewsletter_consent.confirmed_at', 'config' => ['type' => 'datetime', 'readOnly' => true]],
        'verified_at' => ['label' => 'webcon_newsletter.db:tx_webconnewsletter_consent.verified_at', 'config' => ['type' => 'datetime', 'readOnly' => true]],
        'withdrawn_at' => ['label' => 'webcon_newsletter.db:tx_webconnewsletter_consent.withdrawn_at', 'config' => ['type' => 'datetime', 'readOnly' => true]],
        'withdrawal_source' => ['label' => 'webcon_newsletter.db:tx_webconnewsletter_consent.withdrawal_source', 'config' => ['type' => 'input', 'readOnly' => true]],
        'state' => ['label' => 'webcon_newsletter.db:tx_webconnewsletter_consent.state', 'config' => ['type' => 'input', 'readOnly' => true]],
        'delivery' => ['label' => 'webcon_newsletter.db:tx_webconnewsletter_consent.delivery', 'config' => ['type' => 'input', 'readOnly' => true]],
        'attempts' => ['label' => 'webcon_newsletter.db:tx_webconnewsletter_consent.attempts', 'config' => ['type' => 'number', 'readOnly' => true]],
        'next_attempt_at' => ['label' => 'webcon_newsletter.db:tx_webconnewsletter_consent.next_attempt_at', 'config' => ['type' => 'datetime', 'readOnly' => true]],
        'error_code' => ['label' => 'webcon_newsletter.db:tx_webconnewsletter_consent.error_code', 'config' => ['type' => 'input', 'readOnly' => true]],
    ],
];
