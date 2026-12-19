<?php

declare(strict_types=1);

// The fields the seeder fills, with the names Desiderio's Content Blocks give them.
(static function (): void {
    $types = [
        'desiderio_alert' => 'header, description, variant, icon',
        'desiderio_howtosteps' => 'header, desiderio_howtosteps_items',
        'desiderio_featurelist' => 'header, shadcn_layout, desiderio_featurelist_items',
        'desiderio_contenthighlight' => 'header, content, variant, alignment, link, link_text',
        'desiderio_ctainline' => 'header, description_text, cta_text, cta_link',
        'desiderio_newslettersignup' => 'header, subheadline, privacy_text, desiderio_newslettersignup_points',
    ];
    $children = [
        'desiderio_howtosteps_items' => 'how_to_steps_items',
        'desiderio_featurelist_items' => 'feature_list_items',
        'desiderio_newslettersignup_points' => 'newsletter_signup_points',
    ];
    $columns = &$GLOBALS['TCA']['tt_content']['columns'];
    foreach (['description', 'content', 'description_text', 'cta_text', 'link_text', 'subheadline', 'privacy_text'] as $field) {
        $columns[$field] = ['label' => $field, 'config' => ['type' => 'text']];
    }
    foreach (['variant', 'icon', 'shadcn_layout', 'alignment'] as $field) {
        $columns[$field] = ['label' => $field, 'config' => ['type' => 'input']];
    }
    foreach (['link', 'cta_link'] as $field) {
        $columns[$field] = ['label' => $field, 'config' => ['type' => 'link']];
    }
    foreach ($children as $field => $table) {
        $columns[$field] = ['label' => $field, 'config' => ['type' => 'inline', 'foreign_table' => $table, 'foreign_field' => 'foreign_table_parent_uid', 'foreign_sortby' => 'sorting']];
    }
    foreach ($types as $type => $fields) {
        $GLOBALS['TCA']['tt_content']['columns']['CType']['config']['items'][] = ['label' => $type, 'value' => $type, 'group' => 'default'];
        $GLOBALS['TCA']['tt_content']['types'][$type] = ['showitem' => 'CType, sys_language_uid, l18n_parent, hidden, ' . $fields];
    }
})();
