<?php

it('allows adding a module to a page', function () {
    $page = openModularityEditor(createPage('Test Page'));

    addTextModule($page, 'content-area-top', 'Test Text Module', 'This is a test text module.');

    // Save the page's modules.
    $page->click('#publish')
        ->assertSee('Test Text Module');

    // View the page. After saving there is no "View Page" link, so go by ID.
    $page->navigate(siteUrl('/?page_id=' . modularityEditorPostId($page)))
        ->assertSee('Test Text Module')
        ->assertSee('This is a test text module.');
});
