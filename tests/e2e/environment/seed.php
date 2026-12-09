<?php
/**
 * Seed data for the clean e2e environment. Runs once per network site via
 *   wp eval-file - --url=<site>
 * from environment/test-clean.sh, after WordPress is installed and before Pest runs.
 * Keep it idempotent.
 */

$options = get_option('modularity-options') ?: [];

// Modularity: enable modules on pages.
$options['enabled-post-types'] = array_values(array_unique(array_merge(
    $options['enabled-post-types'] ?? [],
    ['page']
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

foreach ($pageTemplates as $template) {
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
    implode(', ', $pageTemplates)
));
