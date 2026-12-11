<?php

/*
 * Post type modules ("Posttyp moduler"): modules shown on every single post of
 * a post type.
 *
 * Uses the post type that environment/seed.php creates (E2E_POST_TYPE) and its
 * post, "E2E Post".
 */

it('allows adding a module to all posts of a post type', function () {
    $page = openPostTypeModulesEditor(E2E_POST_TYPE);

    addTextModule($page, 'content-area-top', 'Post Type Text Module', 'This is a post type text module.');

    $page->click('#publish')
        ->assertSee('Modules saved')
        ->assertSee('Post Type Text Module');

    // The module is saved: it is still there after reloading the editor.
    $page->navigate(siteUrl('/wp/wp-admin/options.php?page=modularity-editor&id=single-' . E2E_POST_TYPE))
        ->assertSee('Post Type Text Module');

    // The seeded post shows it, without having any modules of its own.
    $page->navigate(siteUrl(sprintf('/?%s=e2e-post', E2E_POST_TYPE)))
        ->assertSee('E2E Post')
        ->assertSee('Post Type Text Module')
        ->assertSee('This is a post type text module.');
});
