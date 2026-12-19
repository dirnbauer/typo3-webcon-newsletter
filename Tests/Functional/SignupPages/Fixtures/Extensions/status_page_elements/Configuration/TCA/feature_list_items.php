<?php

declare(strict_types=1);

return [
    'ctrl' => [
        'title' => 'feature_list_items',
        'label' => 'title',
        'delete' => 'deleted',
        'sortby' => 'sorting',
        'hideTable' => true,
        'versioningWS' => true,
        'languageField' => 'sys_language_uid',
        'transOrigPointerField' => 'l10n_parent',
        'security' => ['ignorePageTypeRestriction' => true],
    ],
    'columns' => [
        'icon' => ['label' => 'icon', 'config' => ['type' => 'text']],
        'title' => ['label' => 'title', 'config' => ['type' => 'text']],
        'description' => ['label' => 'description', 'config' => ['type' => 'text']],
        'foreign_table_parent_uid' => ['config' => ['type' => 'passthrough']],
    ],
    'types' => ['0' => ['showitem' => 'sys_language_uid, l10n_parent, icon, title, description']],
];
