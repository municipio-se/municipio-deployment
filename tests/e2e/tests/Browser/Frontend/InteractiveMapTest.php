<?php

/*
 * Interactive map block (acf/interactivemap, Modularity's "Interactive map"
 * module), added to a page's content in the block editor.
 *
 * Municipio uses the block editor only for pages with the "One Page"
 * template: environment/seed.php sets that mode.
 */

const INTERACTIVE_MAP = '.interactive-map[data-js-interactive-map]';

it('shows an interactive map block added in the block editor on the site', function () {
    $page = loginAsSuperadmin();
    $pageId = publishOnePage($page, 'Interactive Map Page');

    insertBlock($page, 'Interactive map', 'acf/interactivemap');

    // The block's fields are in the sidebar.
    $fields = '.block-editor-block-inspector';
    $mapField = $fields . ' .acf-openstreetmap';

    $page->select($fields . ' [data-name="mod_interactive_map_size"] select', 'small')
        // Clicking the map adds a marker there and opens the marker's form.
        ->click($mapField . ' [data-js-openstreetmap-map]')
        ->assertPresent($mapField . ' [data-js-field-edit-overlay].is-open')
        ->fill($mapField . ' [data-js-field-edit-title] input', 'E2E Map Marker')
        ->fill($mapField . ' [data-js-field-edit-description] textarea', 'A marker added by the e2e tests.')
        ->click($mapField . ' [data-js-field-edit-save]')
        ->assertSeeIn($mapField . ' [data-js-markers-list]', 'E2E Map Marker')
        // Open the map on the site where it is in the editor, around the
        // marker. Without a start position the site centers the map on
        // Helsingborg, while the editor's map opens elsewhere.
        ->click($mapField . ' [acf-openstreetmap-set-start-position]');

    waitForBlockContent($page, 'A marker added by the e2e tests.');
    waitForBlockContent($page, '\\u0022startPosition\\u0022:{\\u0022latlng');
    saveInBlockEditor($page);

    $page->navigate(siteUrl('/?page_id=' . $pageId))
        ->assertPresent(INTERACTIVE_MAP)
        // The script has turned the placeholder into a Leaflet map, with map
        // tiles and the marker.
        ->assertPresent(INTERACTIVE_MAP . ' .openstreetmap .leaflet-container')
        ->assertPresent(INTERACTIVE_MAP . ' .leaflet-tile-pane .leaflet-tile')
        ->assertPresent(INTERACTIVE_MAP . ' .leaflet-marker-pane .interactive-map__marker')
        ->assertNoJavaScriptErrors();

    // The map has the "small" size (400px high) and fills the content's width.
    $size = $page->script(sprintf(
        '() => { const r = document.querySelector(%s).getBoundingClientRect(); return [r.width, r.height]; }',
        json_encode(INTERACTIVE_MAP . ' .leaflet-container')
    ));

    expect($size[1])->toEqual(400)
        ->and($size[0])->toBeGreaterThan(400);

    expect($page->script(sprintf(
        '() => document.querySelectorAll(%s).length',
        json_encode(INTERACTIVE_MAP . ' .interactive-map__marker')
    )))->toBe(1);

    // Clicking the marker opens its info panel.
    $page->click(INTERACTIVE_MAP . ' .interactive-map__marker')
        ->assertPresent(INTERACTIVE_MAP . ' [data-js-interactive-map-marker-info-container].is-open')
        ->assertSeeIn(INTERACTIVE_MAP . ' [data-js-interactive-map-marker-info-title]', 'E2E Map Marker')
        ->assertSeeIn(INTERACTIVE_MAP . ' [data-js-interactive-map-marker-info-description]', 'A marker added by the e2e tests.');
});
