<?php

/*
 * Helpers for Municipio's schema data and external content settings
 * (Settings → Post type schema settings, Settings → External Content).
 *
 * Both are ACF repeaters on options pages. Fields are found by their ACF keys,
 * which don't change with the site's language.
 */

/**
 * The post type that environment/seed.php creates for the external content
 * tests.
 */
const E2E_EVENT_POST_TYPE = 'e2e-event';

/** The notice an ACF options page shows after saving. */
const ACF_OPTIONS_SAVED_NOTICE = '.acf-admin-notice.notice-success';

/**
 * Log in and connect a post type to a schema type, e.g. "Event", on the
 * "Post type schema settings" page.
 */
function setSchemaTypeForPostType(string $postType, string $schemaType)
{
    $page = loginAsSuperadmin()
        ->navigate(siteUrl('/wp/wp-admin/options-general.php?page=mun-post-type-schema-settings'));

    $row = addRepeaterRow($page, 'field_66da9e0affa64'); // post_type_schema_types

    return $page
        ->select($row . ' [data-key="field_66da9e38ffa65"] select', $postType) // post_type
        ->select($row . ' [data-key="field_66da9e4dffa66"] select', $schemaType) // schema_type
        ->click('#publish')
        ->assertPresent(ACF_OPTIONS_SAVED_NOTICE);
}

/**
 * Add a JSON file as the external content source of a post type, on the
 * "External Content" settings page. The post type needs a schema type first.
 *
 * @param string $filePath Path to the file on the server running WordPress.
 */
function addJsonExternalContentSource($page, string $postType, string $filePath)
{
    $page->navigate(siteUrl('/wp/wp-admin/options-general.php?page=mun-external-content-settings'));

    $row = addRepeaterRow($page, 'field_66da923803552'); // external_content_sources

    return $page
        ->select($row . ' [data-key="field_66da926c03553"] select', $postType) // post_type
        ->select($row . ' [data-key="field_66da92a003554"] select', 'json') // source_type
        ->fill($row . ' [data-key="field_66da92db03555"] input', $filePath) // source_json_file_path
        ->click('#publish')
        ->assertPresent(ACF_OPTIONS_SAVED_NOTICE);
}

/**
 * Sync a post type from its external content source with the "Sync all posts
 * from remote source" button on its post list, and wait for the sync to finish.
 */
function syncExternalContent($page, string $postType)
{
    $page->navigate(siteUrl('/wp/wp-admin/edit.php?post_type=' . $postType))
        ->click(sprintf('[data-js-progress-url*="post_type=%s"]', $postType));

    // The button shows its progress, and then the sync's result, in the label
    // of a progress bar next to it. A failed sync shows an error message
    // instead (see the screenshot of a failed test).
    return $page->assertPresent('progress-bar-with-label[label^="Sync completed"]');
}

/**
 * Add a row to an ACF repeater and return a selector for it. Expects the
 * repeater to have no rows yet, as on a fresh site.
 *
 * @param string $fieldKey The repeater's ACF field key.
 */
function addRepeaterRow($page, string $fieldKey): string
{
    $repeater = sprintf('.acf-field[data-key="%s"]', $fieldKey);

    // Only the repeater's own button: rows can hold repeaters of their own.
    $page->click($repeater . ' > .acf-input > .acf-repeater > .acf-actions .acf-repeater-add-row');

    // ACF keeps a hidden template row (.acf-clone) next to the real ones.
    return $repeater . ' .acf-row:not(.acf-clone)';
}

/**
 * The path to a file in environment/fixtures/, as WordPress sees it.
 */
function fixturePath(string $file): string
{
    return rtrim(requireEnv('E2E_FIXTURES_DIR'), '/') . '/' . $file;
}
