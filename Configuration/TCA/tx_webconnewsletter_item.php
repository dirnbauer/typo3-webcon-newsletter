<?php

declare(strict_types=1);

/*
 * A process record: written by the newsletter's own classes only, so every column is read-only and the
 * table stays out of the record list. Not workspace-aware, because what it describes happens outside
 * TYPO3. The table exists in TCA for its permissions (tables_modify).
 */
return [
    'ctrl' => [
        'title' => 'webcon_newsletter.db:tx_webconnewsletter_item',
        'label' => 'title',
        'crdate' => 'crdate',
        'tstamp' => 'tstamp',
        'delete' => 'deleted',
        'default_sortby' => 'issue, sorting',
        'hideTable' => true,
        'versioningWS' => false,
        'iconfile' => 'EXT:webcon_newsletter/Resources/Public/Icons/issue.svg',
    ],
    'types' => [
        '0' => ['showitem' => 'issue, sorting, source, record_table, record_uid, origin, title, text, text_source, ai_draft, ai_state, ai_model, ai_generated_at, ai_accepted_by, ai_accepted_at, show_image, image_file, ai_image_file, ai_image_alt, url, record_date, excluded'],
    ],
    'columns' => [
        'issue' => ['label' => 'webcon_newsletter.db:tx_webconnewsletter_item.issue', 'config' => ['type' => 'number', 'readOnly' => true]],
        'sorting' => ['label' => 'webcon_newsletter.db:tx_webconnewsletter_item.sorting', 'config' => ['type' => 'number', 'readOnly' => true]],
        'source' => ['label' => 'webcon_newsletter.db:tx_webconnewsletter_item.source', 'config' => ['type' => 'input', 'readOnly' => true]],
        'record_table' => ['label' => 'webcon_newsletter.db:tx_webconnewsletter_item.record_table', 'config' => ['type' => 'input', 'readOnly' => true]],
        'record_uid' => ['label' => 'webcon_newsletter.db:tx_webconnewsletter_item.record_uid', 'config' => ['type' => 'number', 'readOnly' => true]],
        'origin' => ['label' => 'webcon_newsletter.db:tx_webconnewsletter_item.origin', 'config' => ['type' => 'input', 'readOnly' => true]],
        'title' => ['label' => 'webcon_newsletter.db:tx_webconnewsletter_item.title', 'config' => ['type' => 'input', 'readOnly' => true]],
        'text' => ['label' => 'webcon_newsletter.db:tx_webconnewsletter_item.text', 'config' => ['type' => 'text', 'rows' => 5, 'readOnly' => true]],
        'text_source' => ['label' => 'webcon_newsletter.db:tx_webconnewsletter_item.text_source', 'config' => ['type' => 'input', 'readOnly' => true]],
        'ai_draft' => ['label' => 'webcon_newsletter.db:tx_webconnewsletter_item.ai_draft', 'config' => ['type' => 'text', 'rows' => 5, 'readOnly' => true]],
        'ai_state' => ['label' => 'webcon_newsletter.db:tx_webconnewsletter_item.ai_state', 'config' => ['type' => 'input', 'readOnly' => true]],
        'ai_model' => ['label' => 'webcon_newsletter.db:tx_webconnewsletter_item.ai_model', 'config' => ['type' => 'input', 'readOnly' => true]],
        'ai_generated_at' => ['label' => 'webcon_newsletter.db:tx_webconnewsletter_item.ai_generated_at', 'config' => ['type' => 'datetime', 'readOnly' => true]],
        'ai_accepted_by' => ['label' => 'webcon_newsletter.db:tx_webconnewsletter_item.ai_accepted_by', 'config' => ['type' => 'number', 'readOnly' => true]],
        'ai_accepted_at' => ['label' => 'webcon_newsletter.db:tx_webconnewsletter_item.ai_accepted_at', 'config' => ['type' => 'datetime', 'readOnly' => true]],
        'show_image' => ['label' => 'webcon_newsletter.db:tx_webconnewsletter_item.show_image', 'config' => ['type' => 'check', 'renderType' => 'checkboxToggle', 'readOnly' => true]],
        'image_file' => ['label' => 'webcon_newsletter.db:tx_webconnewsletter_item.image_file', 'config' => ['type' => 'number', 'readOnly' => true]],
        'ai_image_file' => ['label' => 'webcon_newsletter.db:tx_webconnewsletter_item.ai_image_file', 'config' => ['type' => 'number', 'readOnly' => true]],
        'ai_image_alt' => ['label' => 'webcon_newsletter.db:tx_webconnewsletter_item.ai_image_alt', 'config' => ['type' => 'input', 'readOnly' => true]],
        'url' => ['label' => 'webcon_newsletter.db:tx_webconnewsletter_item.url', 'config' => ['type' => 'input', 'readOnly' => true]],
        'record_date' => ['label' => 'webcon_newsletter.db:tx_webconnewsletter_item.record_date', 'config' => ['type' => 'datetime', 'readOnly' => true]],
        'excluded' => ['label' => 'webcon_newsletter.db:tx_webconnewsletter_item.excluded', 'config' => ['type' => 'check', 'renderType' => 'checkboxToggle', 'readOnly' => true]],
    ],
];
