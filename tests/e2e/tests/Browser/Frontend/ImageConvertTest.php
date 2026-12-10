<?php

/*
 * ImageConvert: Municipio serves images on the site as WebP, converted from
 * the uploaded file when a page first needs them.
 *
 * Uploads tests/Fixtures/e2e-image.jpg, a 320×200 JPEG.
 */

it('serves an uploaded JPEG as WebP on the site', function () {
    $page = loginAsSuperadmin();

    $attachmentId = uploadMediaFile($page, localFixturePath('e2e-image.jpg'), 'image/jpeg');

    // A post with the image as its featured image, shown on the post
    // ("Display settings" → "Featured image").
    $page->navigate(siteUrl('/wp/wp-admin/post-new.php'))
        ->fill('[name="post_title"]', 'Image Convert Post')
        ->click('[data-key="field_56c33e148efe3"] .acf-switch') // post_single_show_featured_image
        ->assertChecked('#acf-field_56c33e148efe3');

    setFeaturedImage($page, $attachmentId, 'A yellow circle on blue')
        ->click('#publish')
        ->assertPresent('#message');

    $postId = (int) $page->value('#post_ID');

    $page->navigate(siteUrl('/?p=' . $postId))
        ->assertSee('Image Convert Post')
        ->assertPresent('.c-article__feature-image img');

    // The image component renders one <img> per container size and shows the
    // one that fits, so check them all: each is a converted WebP file, none
    // is the uploaded JPEG.
    $sources = $page->script(
        "() => [...document.querySelectorAll('.c-article__feature-image img')].map((img) => img.src)"
    );

    expect($sources)->not->toBeEmpty();

    foreach ($sources as $src) {
        expect($src)->toEndWith('.webp');
        expect(fetchImageInfo($page, $src))->toBe([
            'status'      => 200,
            'contentType' => 'image/webp',
            'format'      => 'webp',
        ], "Not served as WebP: {$src}");
    }
});
