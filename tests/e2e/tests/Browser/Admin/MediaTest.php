<?php

/*
 * Media library: uploading files.
 *
 * Uploads tests/Fixtures/e2e-image.jpg, a 320×200 JPEG.
 */

it('allows uploading an image to the media library', function () {
    $page = loginAsSuperadmin();

    $attachmentId = uploadMediaFile($page, localFixturePath('e2e-image.jpg'), 'image/jpeg');

    expect($attachmentId)->toBeGreaterThan(0);

    // The attachment exists, is an image of the uploaded size, and its file
    // is served: the edit screen's preview loads.
    $page->navigate(siteUrl("/wp/wp-admin/post.php?post={$attachmentId}&action=edit"))
        ->assertSee('e2e-image')
        ->assertSee('JPG')
        ->assertSee('320 by 200 pixels')
        ->assertPresent('.wp_attachment_image img');

    expect(imageHasLoaded($page, '.wp_attachment_image img'))->toBeTrue();

    // It is listed in the media library.
    $page->navigate(siteUrl('/wp/wp-admin/upload.php?mode=list'))
        ->assertPresent("#post-{$attachmentId}");
});
