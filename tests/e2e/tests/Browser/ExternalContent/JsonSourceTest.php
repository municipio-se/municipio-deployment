<?php

/*
 * External content: posts synced into a post type from an external source.
 *
 * Uses the post type that environment/seed.php creates (E2E_EVENT_POST_TYPE)
 * and the events in environment/fixtures/events.json, which are dated far in
 * the future: the event archive hides past events.
 */

it('syncs events from a JSON file and shows them on the site', function () {
    $page = setSchemaTypeForPostType(E2E_EVENT_POST_TYPE, 'Event');

    addJsonExternalContentSource($page, E2E_EVENT_POST_TYPE, fixturePath('events.json'));
    syncExternalContent($page, E2E_EVENT_POST_TYPE);

    $page->navigate(siteUrl('/?post_type=' . E2E_EVENT_POST_TYPE))
        ->assertSee('E2E Concert in the Park')
        ->assertSee('E2E Lecture at the Library');

    // The post's slug comes from the event's name.
    $page->navigate(siteUrl(sprintf('/?%s=e2e-concert-in-the-park', E2E_EVENT_POST_TYPE)))
        ->assertSee('E2E Concert in the Park')
        ->assertSee('An outdoor concert, synced from a JSON file by the e2e tests.')
        ->assertSee('Parkgatan 1, 251 00 Helsingborg');
});
