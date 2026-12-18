<?php
/**
 * Seed data for the clean e2e environment. Runs once per network site via
 *   wp eval-file - --url=<site>
 * from environment/test-clean.sh, after WordPress is installed and before Pest runs.
 * Keep it idempotent.
 */

/**
 * A post type for testing Modularity's archive modules and post type modules.
 * Tests use the same name (E2E_POST_TYPE in tests/Helpers/modularity.php).
 * Post type keys are at most 19 characters.
 */
const E2E_POST_TYPE = 'e2e-post-type';

/** The post type's one post. Its slug, e2e-post, is used by the tests. */
const E2E_POST_TITLE = 'E2E Post';

/**
 * A post type for testing external content. The tests connect it to the Event
 * schema type and sync events into it (E2E_EVENT_POST_TYPE in
 * tests/Helpers/externalContent.php).
 */
const E2E_EVENT_POST_TYPE = 'e2e-event';

/** Municipio's list of custom post types (ACF repeater avabile_dynamic_post_types). */
const MUNICIPIO_POST_TYPES_FIELD = 'field_56b347f3ffb6c';

/** Settings on a post type's own settings page, on the "Post type" tab. */
const MUNICIPIO_POST_TYPE_DISPLAY_NAME_FIELD = 'field_6912b0c4a7e51';
const MUNICIPIO_POST_TYPE_HIERARCHICAL_FIELD = 'field_56b364336050a';

const MODULARITY_OPTIONS = 'modularity-options';

/** Municipio's block editor option (ACF gutenberg_editor_mode). */
const MUNICIPIO_GUTENBERG_MODE_FIELD = 'field_619fa3a2befb9';

/**
 * A user for the password reset tests, a member of every site. Tests use the
 * same login and address (E2E_RESET_USER in tests/Helpers/mail.php). Its
 * password is random: the tests set their own through a reset.
 */
const E2E_RESET_USER = 'e2e-reset';
const E2E_RESET_USER_EMAIL = 'e2e-reset@example.com';

useMainSiteScheme();

createMunicipioPostType(E2E_POST_TYPE, 'E2E Post Type');
createPost(E2E_POST_TYPE, E2E_POST_TITLE);
createMunicipioPostType(E2E_EVENT_POST_TYPE, 'E2E Event');

$templates = array_merge(pageTemplates(), postTypeTemplates(E2E_POST_TYPE));
$areas = moduleAreas();
$modules = availableModules();

enableModularity(['page', E2E_POST_TYPE], $templates, $areas, $modules);

// The block editor only for pages with the "One Page" template, the field's
// default. A new install stores "disabled" instead (Municipio's upgrade sets
// it). Other posts and pages keep the classic editor the other tests use.
update_field(MUNICIPIO_GUTENBERG_MODE_FIELD, 'template', 'option');

addResetUser(E2E_RESET_USER, E2E_RESET_USER_EMAIL);

foreach (get_super_admins() as $login) {
    disableBlockEditorWelcomeGuide(get_user_by('login', $login));
}

WP_CLI::success(sprintf(
    'Seeded %s: %d modules, %d areas on templates %s',
    home_url('/'),
    count($modules),
    count($areas),
    implode(', ', $templates)
));

/**
 * Add a post type to Municipio's custom post types, which registers it with an
 * archive (has_archive).
 *
 * The list only has the post type's slug. Its settings are stored under the
 * post type's own settings page (mun_post_type_<post type>); those not set
 * here keep Municipio's defaults.
 */
function createMunicipioPostType(string $postType, string $displayName): void
{
    $postTypes = get_field(MUNICIPIO_POST_TYPES_FIELD, 'option');
    $postTypes = is_array($postTypes) ? $postTypes : [];

    if (in_array($postType, array_column($postTypes, 'post_type_name'), true)) {
        return;
    }

    $postTypes[] = ['post_type_name' => $postType];

    update_field(MUNICIPIO_POST_TYPES_FIELD, $postTypes, 'option');

    $settings = 'mun_post_type_' . $postType;
    update_field(MUNICIPIO_POST_TYPE_DISPLAY_NAME_FIELD, $displayName, $settings);
    // Hierarchical is the default, and would show posts with the page template.
    // 0, not false: WordPress doesn't store false for an option that is missing.
    update_field(MUNICIPIO_POST_TYPE_HIERARCHICAL_FIELD, 0, $settings);

    // The post type registers on the next request. Have WordPress rebuild its
    // rewrite rules then, so the post type's URLs resolve.
    delete_option('rewrite_rules');
}

/**
 * Publish a post, unless the post type already has one. Besides giving the
 * post type modules a post to show on, this keeps the archive from being
 * empty: Modularity shows no modules on an empty archive.
 */
function createPost(string $postType, string $title): void
{
    $existing = get_posts([
        'post_type' => $postType,
        'post_status' => 'any',
        'numberposts' => 1,
        'fields' => 'ids',
    ]);

    if (!empty($existing)) {
        return;
    }

    wp_insert_post([
        'post_type' => $postType,
        'post_title' => $title,
        'post_status' => 'publish',
    ]);
}

/**
 * Turn on Modularity for the given post types (for one with an archive, this
 * adds its "Archive modules" and "Post type modules" admin pages), enable the
 * module areas on the given templates, and enable the modules.
 *
 * Like ticking the boxes on Modularity's options page, but only adds: what is
 * already enabled stays enabled.
 */
function enableModularity(array $postTypes, array $templates, array $areas, array $modules): void
{
    $options = get_option(MODULARITY_OPTIONS) ?: [];

    $options['enabled-post-types'] = mergeUnique($options['enabled-post-types'] ?? [], $postTypes);
    $options['enabled-modules'] = mergeUnique($options['enabled-modules'] ?? [], $modules);

    foreach ($templates as $template) {
        $options['enabled-areas'][$template] = $areas;
    }

    update_option(MODULARITY_OPTIONS, $options);
}

/**
 * Page templates: the theme's front page and page* core templates, and custom
 * page templates (e.g. one-page.blade.php). Resolved the same way as on
 * Modularity's options page (Modularity\Options\General).
 */
function pageTemplates(): array
{
    $coreTemplates = apply_filters('Modularity/CoreTemplatesInTheme', \Modularity\Helper\Wp::getCoreTemplates());

    $corePageTemplates = array_filter(
        $coreTemplates,
        static fn (string $template): bool => $template === 'front-page' || str_starts_with($template, 'page')
    );

    return array_merge($corePageTemplates, get_page_templates());
}

/**
 * Archive and single templates for a post type: its own (e.g.
 * "archive-<post type>") and the generic ones, which the editor falls back to
 * when the post type's own have no areas.
 */
function postTypeTemplates(string $postType): array
{
    return ['archive', 'archive-' . $postType, 'single', 'single-' . $postType];
}

/**
 * Ids of every module area (sidebar), as Modularity lists them.
 */
function moduleAreas(): array
{
    global $wp_registered_sidebars;

    return array_column(
        apply_filters('Modularity/Templates/Sidebars', array_values($wp_registered_sidebars)),
        'id'
    );
}

/**
 * Ids of every available module. Which exist depends on the active plugins
 * (e.g. mod-frontend-form comes from a plugin).
 */
function availableModules(): array
{
    return array_keys(\Modularity\ModuleManager::$available);
}

/**
 * Don't show the block editor's "Welcome to the editor" guide to a user. It
 * opens over the editor, on top of what the tests click.
 */
function disableBlockEditorWelcomeGuide(WP_User|false $user): void
{
    global $wpdb;

    if (!$user) {
        return;
    }

    $key = $wpdb->get_blog_prefix() . 'persisted_preferences';
    $preferences = get_user_meta($user->ID, $key, true) ?: [];

    $preferences['core/edit-post']['welcomeGuide'] = false;
    $preferences['_modified'] = gmdate('c');

    update_user_meta($user->ID, $key, $preferences);
}

/**
 * Give the current site the main site's URL scheme. The multi-network-urls
 * mu-plugin sets https in the site URL of every new site, but the clean
 * environment only serves http, so the subsite's login page redirected to
 * https and could not be opened.
 */
function useMainSiteScheme(): void
{
    $scheme = parse_url(get_blog_option(get_main_site_id(), 'home'), PHP_URL_SCHEME);

    foreach (['siteurl', 'home'] as $option) {
        $url = get_option($option);
        if ($scheme && $url !== set_url_scheme($url, $scheme)) {
            update_option($option, set_url_scheme($url, $scheme));
        }
    }
}

/**
 * Create the user unless it exists, and make it a subscriber of the current
 * site.
 */
function addResetUser(string $login, string $email): void
{
    $user = get_user_by('login', $login);
    $userId = $user ? $user->ID : wp_insert_user([
        'user_login' => $login,
        'user_email' => $email,
        'user_pass' => wp_generate_password(32),
        'role' => 'subscriber',
    ]);

    if (is_wp_error($userId)) {
        WP_CLI::error($userId->get_error_message());
    }

    if (!is_user_member_of_blog($userId)) {
        add_user_to_blog(get_current_blog_id(), $userId, 'subscriber');
    }
}

function mergeUnique(array $first, array $second): array
{
    return array_values(array_unique(array_merge($first, $second)));
}
