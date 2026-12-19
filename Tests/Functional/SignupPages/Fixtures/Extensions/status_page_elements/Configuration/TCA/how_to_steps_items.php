<?php

declare(strict_types=1);

return [
    'ctrl' => [
        'title' => 'how_to_steps_items',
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
        'title' => ['label' => 'title', 'config' => ['type' => 'text']],
        'content' => ['label' => 'content', 'config' => ['type' => 'text']],
        'foreign_table_parent_uid' => ['config' => ['type' => 'passthrough']],
    ],
    'types' => ['0' => ['showitem' => 'sys_language_uid, l10n_parent, title, content']],
];
