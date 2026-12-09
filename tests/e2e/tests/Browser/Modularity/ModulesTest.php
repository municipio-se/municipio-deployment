<?php

it('allows adding a module to a page', function () {
    $page = openModularityEditor(createPage('Test Page'));

    dragModuleToArea($page, 'mod-text', 'content-area-top');
    openModuleForm($page, 'content-area-top');

    $page->withinFrame('.modularity-modal-iframe', function ($frame) {
        $frame->assertSee('Add new Text')
            ->fill('[name="post_title"]', 'Test Text Module')
            // Use the "Code" tab: the Visual editor hides the #content textarea.
            ->click('#content-html')
            ->fill('#content', 'This is a test text module.')
            ->click('#publish');
    });

    // The modal closes and the module shows in the area. Save the page's modules.
    $page->assertSee('Test Text Module')
        ->click('#publish')
        ->assertSee('Test Text Module');

    // View the page. After saving there is no "View Page" link, so go by ID.
    $page->navigate(siteUrl('/?page_id=' . modularityEditorPostId($page)))
        ->assertSee('Test Text Module')
        ->assertSee('This is a test text module.')
        ->screenshot(fullPage: true);
});
