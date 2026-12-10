<?php
/**
 * Seed data for the clean e2e environment. Runs once per network site via
 *   wp eval-file - --url=<site>
 * from environment/test-clean.sh, after WordPress is installed and before Pest runs.
 * Keep it idempotent.
 */

// A post type for testing Modularity's archive modules and post type modules.
// Registered through Municipio's custom post types option, which always sets
// has_archive. Its key must be at most 19 characters. Tests use the same name
// (E2E_POST_TYPE in tests/Helpers/modularity.php).
const E2E_POST_TYPE = 'e2e-post-type';
const E2E_POST_TYPES_FIELD = 'field_56b347f3ffb6c'; // avabile_dynamic_post_types

$postTypes = get_field(E2E_POST_TYPES_FIELD, 'option');
$postTypes = is_array($postTypes) ? $postTypes : [];

if (!in_array(E2E_POST_TYPE, array_column($postTypes, 'post_type_name'), true)) {
    $postTypes[] = [
        'post_type_name' => E2E_POST_TYPE,
        'display_name' => 'E2E Post Type',
        'slug' => E2E_POST_TYPE,
        'with_front' => true,
        'menu_position' => '25',
        'public' => true,
        'exclude_from_search' => false,
        'show_in_nav_menus' => true,
        'hierarchical' => false,
        'place_under_pages_menu' => false,
        'show_posts_in_sidebar_menu' => false,
        'supports' => [],
        'display_age_notification_on_posts' => false,
    ];

    update_field(E2E_POST_TYPES_FIELD, $postTypes, 'option');

    // The post type registers on the next request. Have WordPress rebuild its
    // rewrite rules then, so its URLs resolve.
    delete_option('rewrite_rules');
}

// A post to show the post type modules on. Modularity also shows no modules
// on an empty archive.
$posts = get_posts([
    'post_type' => E2E_POST_TYPE,
    'post_status' => 'any',
    'numberposts' => 1,
    'fields' => 'ids',
]);

if (empty($posts)) {
    wp_insert_post([
        'post_type' => E2E_POST_TYPE,
        'post_title' => 'E2E Post', // Slug: e2e-post
        'post_status' => 'publish',
    ]);
}

$options = get_option('modularity-options') ?: [];

// Modularity: enable modules on pages, and on the post type above (which adds
// its "Archive modules" and "Post type modules" admin pages).
$options['enabled-post-types'] = array_values(array_unique(array_merge(
    $options['enabled-post-types'] ?? [],
    ['page', E2E_POST_TYPE]
)));

// Modularity: enable every module area on the page templates, so components
// can be added to pages. Templates and areas are resolved the same way as on
// Modularity's options page (Modularity\Options\General).
global $wp_registered_sidebars;

$areas = array_column(
    apply_filters('Modularity/Templates/Sidebars', array_values($wp_registered_sidebars)),
    'id'
);

$coreTemplates = apply_filters(
    'Modularity/CoreTemplatesInTheme',
    \Modularity\Helper\Wp::getCoreTemplates()
);
$pageTemplates = array_merge(
    array_filter(
        $coreTemplates,
        static fn (string $template): bool => $template === 'front-page' || str_starts_with($template, 'page')
    ),
    get_page_templates() // Custom page templates, e.g. one-page.blade.php
);

// Archive and single templates: the generic ones and the ones for the post
// type above. The editor uses the post type's own template (e.g.
// "archive-<post type>") and falls back to the generic one when that has no
// areas.
$postTypeTemplates = ['archive', 'archive-' . E2E_POST_TYPE, 'single', 'single-' . E2E_POST_TYPE];

foreach (array_merge($pageTemplates, $postTypeTemplates) as $template) {
    $options['enabled-areas'][$template] = $areas;
}

// Modularity: enable every available module, like ticking all boxes under
// "Modules" on the options page. Which modules exist depends on the active
// plugins (e.g. mod-frontend-form comes from a plugin).
$modules = array_keys(\Modularity\ModuleManager::$available);

$options['enabled-modules'] = array_values(array_unique(array_merge(
    $options['enabled-modules'] ?? [],
    $modules
)));

update_option('modularity-options', $options);

WP_CLI::success(sprintf(
    'Seeded %s: %d modules, %d areas on templates %s',
    home_url('/'),
    count($options['enabled-modules']),
    count($areas),
    implode(', ', array_merge($pageTemplates, $postTypeTemplates))
));
