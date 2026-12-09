<?php

/*
 * Archive modules ("Arkivmoduler"): modules shown on a post type's archive.
 *
 * Uses the e2e-archive post type, which environment/seed.php registers with an
 * archive, enables in Modularity and gives one post.
 */

const ARCHIVE_POST_TYPE = 'e2e-archive';

it('allows adding a module to a post type archive', function () {
    $page = openArchiveModulesEditor(ARCHIVE_POST_TYPE);

    addTextModule($page, 'content-area-top', 'Archive Text Module', 'This is an archive text module.');

    $page->click('#publish')
        ->assertSee('Modules saved')
        ->assertSee('Archive Text Module');

    // The module is saved: it is still there after reloading the editor.
    $page->navigate(siteUrl('/wp/wp-admin/options.php?page=modularity-editor&id=archive-' . ARCHIVE_POST_TYPE))
        ->assertSee('Archive Text Module');

    $page->navigate(siteUrl('/?post_type=' . ARCHIVE_POST_TYPE))
        ->assertSee('Archive Text Module')
        ->assertSee('This is an archive text module.');
});
