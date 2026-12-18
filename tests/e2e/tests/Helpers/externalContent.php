<?php

/*
 * Helpers for a post type's schema type and import source, which are set on
 * the "Settings" page in the post type's own admin menu (e.g. Events →
 * Settings).
 *
 * Fields and tabs are found by their ACF keys, which don't change with the
 * site's language.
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
 * "Content" tab of the post type's settings page.
 */
function setSchemaTypeForPostType(string $postType, string $schemaType)
{
    return loginAsSuperadmin()
        ->navigate(postTypeSettingsUrl($postType))
        ->click('.acf-tab-group .acf-tab-button[data-key="field_6940b7a1c3d21"]') // Content
        ->select('[data-key="field_66da9e4dffa66"] select', $schemaType) // schema_type
        ->click('#publish')
        ->assertPresent(ACF_OPTIONS_SAVED_NOTICE);
}

/**
 * Import a post type from a JSON file, on the "Import" tab of the post type's
 * settings page. The tab only shows once the post type has a schema type.
 *
 * @param string $filePath Path to the file on the server running WordPress.
 */
function setJsonImportSource($page, string $postType, string $filePath)
{
    return $page
        ->navigate(postTypeSettingsUrl($postType))
        ->click('.acf-tab-group .acf-tab-button[data-key="field_6940b7a1c3d22"]') // Import
        ->select('[data-key="field_66da92a003554"] select', 'json') // source_type
        ->fill('[data-key="field_66da92db03555"] input', $filePath) // source_json_file_path
        ->click('#publish')
        ->assertPresent(ACF_OPTIONS_SAVED_NOTICE);
}

/**
 * The URL of a post type's settings page.
 */
function postTypeSettingsUrl(string $postType): string
{
    return siteUrl(sprintf('/wp/wp-admin/edit.php?post_type=%1$s&page=mun-post-type-settings-%1$s', $postType));
}

/**
 * Sync a post type from its import source with the "Sync all posts from
 * remote source" button on its post list, and wait for the sync to finish.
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
 * The path to a file in environment/fixtures/, as WordPress sees it.
 */
function fixturePath(string $file): string
{
    return rtrim(requireEnv('E2E_FIXTURES_DIR'), '/') . '/' . $file;
}
