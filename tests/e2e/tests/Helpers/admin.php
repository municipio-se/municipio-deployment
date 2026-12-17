<?php

/*
 * Helpers for the WordPress admin.
 */

/**
 * Log in as the network admin (E2E_ADMIN_USER / E2E_ADMIN_PASSWORD) and
 * return the page after submitting the login form.
 */
function loginAsSuperadmin()
{
    return visit(siteUrl('/wp/wp-login.php'))
        ->fill('#user_login', requireEnv('E2E_ADMIN_USER'))
        ->fill('#user_pass', requireEnv('E2E_ADMIN_PASSWORD'))
        ->click('#wp-submit');
}

/**
 * Log in, publish a post of the given type from its admin menu, and return
 * the edit screen after publishing.
 *
 * @param string $menu The admin menu item id, e.g. "#menu-posts".
 */
function publishFromAdmin(string $menu, string $title)
{
    $page = loginAsSuperadmin()
        ->click($menu)
        ->click('.page-title-action');

    return suspendAutosave(waitForPageLoad($page))
        ->fill('[name="post_title"]', $title)
        ->click('#publish')
        ->assertPresent('#message');
}

/**
 * Turn off autosave in the classic editor open in a page or frame.
 *
 * WordPress autosaves a new post shortly after its title field loses focus,
 * and ignores clicks on "Publish" while it does. On a slow machine a test
 * can click at just that moment, and the post is never published.
 */
function suspendAutosave($page)
{
    $page->script('() => wp.autosave.server.suspend()');

    return $page;
}

function createPost(string $title = 'Test Post')
{
    return publishFromAdmin('#menu-posts', $title);
}

function createPage(string $title = 'Test Page')
{
    return publishFromAdmin('#menu-pages', $title);
}
