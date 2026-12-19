<?php

declare(strict_types=1);

return [
    'ctrl' => [
        'title' => 'newsletter_signup_points',
        'label' => 'text',
        'delete' => 'deleted',
        'sortby' => 'sorting',
        'hideTable' => true,
        'versioningWS' => true,
        'languageField' => 'sys_language_uid',
        'transOrigPointerField' => 'l10n_parent',
        'security' => ['ignorePageTypeRestriction' => true],
    ],
    'columns' => [
        'text' => ['label' => 'text', 'config' => ['type' => 'text']],
        'foreign_table_parent_uid' => ['config' => ['type' => 'passthrough']],
    ],
    'types' => ['0' => ['showitem' => 'sys_language_uid, l10n_parent, text']],
];
