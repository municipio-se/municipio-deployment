<?php

/*
 * Helpers for the block editor (Gutenberg).
 *
 * Municipio turns the block editor on only for pages with the "One Page"
 * template (option gutenberg_editor_mode, default "template"). Other posts
 * and pages use the classic editor.
 */

const ONE_PAGE_TEMPLATE = 'one-page.blade.php';

/**
 * Publish a page with the "One Page" template and open it in the block
 * editor. Returns the page's id.
 *
 * A new page has no template yet, so it opens in the classic editor; after
 * publishing, WordPress reopens it in the block editor.
 */
function publishOnePage($page, string $title): int
{
    $page->navigate(siteUrl('/wp/wp-admin/post-new.php?post_type=page'))
        ->fill('[name="post_title"]', $title)
        ->select('#page_template', ONE_PAGE_TEMPLATE)
        ->click('#publish');

    waitForBlockEditor($page);

    return (int) $page->script('() => wp.data.select("core/editor").getCurrentPostId()');
}

/**
 * Wait for the block editor to load.
 *
 * environment/seed.php turns off the editor's welcome guide, which would
 * cover the editor. On a site that wasn't seeded, the guide stays open.
 */
function waitForBlockEditor($page)
{
    $page->assertPresent('.block-editor');

    return waitUntil($page, 'window.wp?.data?.select("core/editor")?.getCurrentPostId()')
        ->assertNotPresent('.edit-post-welcome-guide');
}

/**
 * Insert a block with the block inserter, by searching for its title.
 *
 * @param string $name The block's name, e.g. "acf/interactivemap".
 */
function insertBlock($page, string $title, string $name)
{
    return $page->click('.editor-document-tools__inserter-toggle')
        ->fill('.block-editor-inserter__search input', $title)
        ->click('.editor-block-list-item-' . str_replace('/', '-', $name));
}

/**
 * Wait until the block editor's content contains the given text. ACF copies
 * a block's fields into the block a moment after they change, so a save right
 * after editing a field could miss the change.
 */
function waitForBlockContent($page, string $text)
{
    $textJs = json_encode($text);

    return waitUntil($page, "wp.data.select('core/editor').getEditedPostContent().includes($textJs)");
}

/**
 * Save the post open in the block editor ("Save" / "Update") and wait until
 * it is saved.
 */
function saveInBlockEditor($page)
{
    $page->click('.editor-post-publish-button');

    return waitUntil($page, '!wp.data.select("core/editor").isSavingPost() && !wp.data.select("core/editor").isEditedPostDirty()');
}
