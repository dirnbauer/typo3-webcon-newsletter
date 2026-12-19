<?php

declare(strict_types=1);

/*
 * A process record: written by the newsletter's own classes only, so every column is read-only and the
 * table stays out of the record list. Not workspace-aware, because what it describes happens outside
 * TYPO3. The table exists in TCA for its permissions (tables_modify).
 */
return [
    'ctrl' => [
        'title' => 'webcon_newsletter.db:tx_webconnewsletter_issue',
        'label' => 'title',
        'crdate' => 'crdate',
        'tstamp' => 'tstamp',
        'delete' => 'deleted',
        'default_sortby' => 'crdate DESC',
        'hideTable' => true,
        'versioningWS' => false,
        'iconfile' => 'EXT:webcon_newsletter/Resources/Public/Icons/issue.svg',
    ],
    'types' => [
        '0' => ['showitem' => 'site_identifier, title, occasion, sys_language_uid, issue_date, send_at, subject, preheader, intro, sources, list_ids, segment_ids, exclusion_list_ids, sender_id, reply_to, consent_confirmed_by, consent_confirmed_at, preset, state, transport, handover_uuid, brevo_campaign_id, html_snapshot, text_snapshot, content_hash, html_bytes, approved_by, approved_at, edited_by, edited_at, test_sent_at, handed_over_at, sent_at, last_error, statistics, statistics_read_at, cruser_id'],
    ],
    'columns' => [
        'site_identifier' => ['label' => 'webcon_newsletter.db:tx_webconnewsletter_issue.site_identifier', 'config' => ['type' => 'input', 'readOnly' => true]],
        'title' => ['label' => 'webcon_newsletter.db:tx_webconnewsletter_issue.title', 'config' => ['type' => 'input', 'readOnly' => true]],
        'occasion' => ['label' => 'webcon_newsletter.db:tx_webconnewsletter_issue.occasion', 'config' => ['type' => 'input', 'readOnly' => true]],
        'sys_language_uid' => ['label' => 'webcon_newsletter.db:tx_webconnewsletter_issue.sys_language_uid', 'config' => ['type' => 'number', 'readOnly' => true]],
        'issue_date' => ['label' => 'webcon_newsletter.db:tx_webconnewsletter_issue.issue_date', 'config' => ['type' => 'datetime', 'format' => 'date', 'dbType' => 'date', 'nullable' => true, 'readOnly' => true]],
        'send_at' => ['label' => 'webcon_newsletter.db:tx_webconnewsletter_issue.send_at', 'config' => ['type' => 'datetime', 'readOnly' => true]],
        'subject' => ['label' => 'webcon_newsletter.db:tx_webconnewsletter_issue.subject', 'config' => ['type' => 'input', 'readOnly' => true]],
        'preheader' => ['label' => 'webcon_newsletter.db:tx_webconnewsletter_issue.preheader', 'config' => ['type' => 'input', 'readOnly' => true]],
        'intro' => ['label' => 'webcon_newsletter.db:tx_webconnewsletter_issue.intro', 'config' => ['type' => 'text', 'rows' => 5, 'readOnly' => true]],
        'sources' => ['label' => 'webcon_newsletter.db:tx_webconnewsletter_issue.sources', 'config' => ['type' => 'json', 'readOnly' => true]],
        'list_ids' => ['label' => 'webcon_newsletter.db:tx_webconnewsletter_issue.list_ids', 'config' => ['type' => 'json', 'readOnly' => true]],
        'segment_ids' => ['label' => 'webcon_newsletter.db:tx_webconnewsletter_issue.segment_ids', 'config' => ['type' => 'json', 'readOnly' => true]],
        'exclusion_list_ids' => ['label' => 'webcon_newsletter.db:tx_webconnewsletter_issue.exclusion_list_ids', 'config' => ['type' => 'json', 'readOnly' => true]],
        'sender_id' => ['label' => 'webcon_newsletter.db:tx_webconnewsletter_issue.sender_id', 'config' => ['type' => 'number', 'readOnly' => true]],
        'reply_to' => ['label' => 'webcon_newsletter.db:tx_webconnewsletter_issue.reply_to', 'config' => ['type' => 'input', 'readOnly' => true]],
        'consent_confirmed_by' => ['label' => 'webcon_newsletter.db:tx_webconnewsletter_issue.consent_confirmed_by', 'config' => ['type' => 'number', 'readOnly' => true]],
        'consent_confirmed_at' => ['label' => 'webcon_newsletter.db:tx_webconnewsletter_issue.consent_confirmed_at', 'config' => ['type' => 'datetime', 'readOnly' => true]],
        'preset' => ['label' => 'webcon_newsletter.db:tx_webconnewsletter_issue.preset', 'config' => ['type' => 'input', 'readOnly' => true]],
        'state' => ['label' => 'webcon_newsletter.db:tx_webconnewsletter_issue.state', 'config' => ['type' => 'input', 'readOnly' => true]],
        'transport' => ['label' => 'webcon_newsletter.db:tx_webconnewsletter_issue.transport', 'config' => ['type' => 'input', 'readOnly' => true]],
        'handover_uuid' => ['label' => 'webcon_newsletter.db:tx_webconnewsletter_issue.handover_uuid', 'config' => ['type' => 'input', 'readOnly' => true]],
        'brevo_campaign_id' => ['label' => 'webcon_newsletter.db:tx_webconnewsletter_issue.brevo_campaign_id', 'config' => ['type' => 'number', 'readOnly' => true]],
        'html_snapshot' => ['label' => 'webcon_newsletter.db:tx_webconnewsletter_issue.html_snapshot', 'config' => ['type' => 'text', 'rows' => 5, 'readOnly' => true]],
        'text_snapshot' => ['label' => 'webcon_newsletter.db:tx_webconnewsletter_issue.text_snapshot', 'config' => ['type' => 'text', 'rows' => 5, 'readOnly' => true]],
        'content_hash' => ['label' => 'webcon_newsletter.db:tx_webconnewsletter_issue.content_hash', 'config' => ['type' => 'input', 'readOnly' => true]],
        'html_bytes' => ['label' => 'webcon_newsletter.db:tx_webconnewsletter_issue.html_bytes', 'config' => ['type' => 'number', 'readOnly' => true]],
        'approved_by' => ['label' => 'webcon_newsletter.db:tx_webconnewsletter_issue.approved_by', 'config' => ['type' => 'number', 'readOnly' => true]],
        'approved_at' => ['label' => 'webcon_newsletter.db:tx_webconnewsletter_issue.approved_at', 'config' => ['type' => 'datetime', 'readOnly' => true]],
        'edited_by' => ['label' => 'webcon_newsletter.db:tx_webconnewsletter_issue.edited_by', 'config' => ['type' => 'number', 'readOnly' => true]],
        'edited_at' => ['label' => 'webcon_newsletter.db:tx_webconnewsletter_issue.edited_at', 'config' => ['type' => 'datetime', 'readOnly' => true]],
        'test_sent_at' => ['label' => 'webcon_newsletter.db:tx_webconnewsletter_issue.test_sent_at', 'config' => ['type' => 'datetime', 'readOnly' => true]],
        'handed_over_at' => ['label' => 'webcon_newsletter.db:tx_webconnewsletter_issue.handed_over_at', 'config' => ['type' => 'datetime', 'readOnly' => true]],
        'sent_at' => ['label' => 'webcon_newsletter.db:tx_webconnewsletter_issue.sent_at', 'config' => ['type' => 'datetime', 'readOnly' => true]],
        'last_error' => ['label' => 'webcon_newsletter.db:tx_webconnewsletter_issue.last_error', 'config' => ['type' => 'text', 'rows' => 5, 'readOnly' => true]],
        'statistics' => ['label' => 'webcon_newsletter.db:tx_webconnewsletter_issue.statistics', 'config' => ['type' => 'json', 'readOnly' => true]],
        'statistics_read_at' => ['label' => 'webcon_newsletter.db:tx_webconnewsletter_issue.statistics_read_at', 'config' => ['type' => 'datetime', 'readOnly' => true]],
        'cruser_id' => ['label' => 'webcon_newsletter.db:tx_webconnewsletter_issue.cruser_id', 'config' => ['type' => 'number', 'readOnly' => true]],
    ],
];
