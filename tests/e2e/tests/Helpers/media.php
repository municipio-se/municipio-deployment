<?php

/*
 * Helpers for the WordPress media library (Media → Add New Media File).
 */

/**
 * The path to a file in tests/Fixtures/, on the machine running the tests.
 * Unlike fixturePath(), which points at files WordPress reads on the server,
 * these are files the browser sends, such as uploads.
 */
function localFixturePath(string $file): string
{
    return dirname(__DIR__) . '/Fixtures/' . $file;
}

/**
 * Upload a file through "Add New Media File", with WordPress' multi-file
 * uploader. Waits until the upload has finished and returns the new
 * attachment's id.
 *
 * @param string $filePath Path to the file on the machine running the tests.
 */
function uploadMediaFile($page, string $filePath, string $mimeType): int
{
    $page->navigate(siteUrl('/wp/wp-admin/media-new.php'))
        ->assertPresent('#plupload-upload-ui input[type="file"]');

    setInputFile($page, '#plupload-upload-ui input[type="file"]', $filePath, $mimeType);

    // Each upload gets a row with an "Edit" link once WordPress has created
    // the attachment. A failed upload shows .error-div instead.
    $page->assertPresent('#media-items .media-item a.edit-attachment');

    $href = (string) $page->script(
        "() => document.querySelector('#media-items .media-item a.edit-attachment').href"
    );

    parse_str((string) parse_url($href, PHP_URL_QUERY), $query);

    return (int) ($query['post'] ?? 0);
}

/**
 * Choose a file in a file input, as if the user had picked it.
 *
 * The plugin's attach() sends Playwright the file's path, which Playwright
 * refuses when it doesn't run on the same machine as the tests ("localPaths
 * are not allowed when the client is not local"). This sends the file's
 * contents into the page instead, sets them on the input and fires "change".
 */
function setInputFile($page, string $selector, string $filePath, string $mimeType)
{
    $contents = file_get_contents($filePath);

    if ($contents === false) {
        throw new RuntimeException("Cannot read {$filePath}.");
    }

    $selectorJs = json_encode($selector);
    $nameJs = json_encode(basename($filePath));
    $typeJs = json_encode($mimeType);
    $dataJs = json_encode(base64_encode($contents));

    $page->script(<<<JS
        () => {
            const input = document.querySelector($selectorJs);
            const bytes = Uint8Array.from(atob($dataJs), (c) => c.charCodeAt(0));
            const transfer = new DataTransfer();
            transfer.items.add(new File([bytes], $nameJs, { type: $typeJs }));
            input.files = transfer.files;
            input.dispatchEvent(new Event('change', { bubbles: true }));
        }
        JS);

    return $page;
}

/**
 * Whether the image matching a selector has loaded: the browser fetched and
 * decoded it, so it has a size.
 */
function imageHasLoaded($page, string $selector): bool
{
    $selectorJs = json_encode($selector);

    return (bool) $page->script(<<<JS
        async () => {
            const img = document.querySelector($selectorJs);
            if (!img) return false;
            await img.decode().catch(() => {});
            return img.complete && img.naturalWidth > 0;
        }
        JS);
}

/**
 * Set an attachment as the featured image of the post open in the classic
 * editor, through "Set featured image" and the media library modal. The post
 * still has to be saved.
 *
 * Municipio refuses to save a post whose featured image has no alt text, so
 * this sets the image's alt text in the modal too.
 */
function setFeaturedImage($page, int $attachmentId, string $altText)
{
    return $page->click('#set-post-thumbnail')
        // The modal opens on "Upload files" when the post has no media yet.
        ->click('.media-modal #menu-item-browse')
        ->click(sprintf('.media-modal .attachments .attachment[data-id="%d"]', $attachmentId))
        // The alt text is saved to the attachment when the field changes.
        ->fill('.media-modal #attachment-details-alt-text', $altText)
        ->keys('.media-modal #attachment-details-alt-text', 'Tab')
        ->click('.media-modal .media-button-select')
        // The meta box shows the image and keeps its id for saving.
        ->assertPresent('#postimagediv img')
        ->assertValue('#_thumbnail_id', (string) $attachmentId);
}

/**
 * Fetch a URL from the page, with the browser's cookies, and describe the
 * response: its status, Content-Type and the file's real format, read from
 * its first bytes ("jpeg", "png", "webp" or "unknown").
 *
 * @return array{status: int, contentType: string, format: string}
 */
function fetchImageInfo($page, string $url): array
{
    $urlJs = json_encode($url);

    return $page->script(<<<JS
        async () => {
            const response = await fetch($urlJs, { cache: 'no-store' });
            const bytes = new Uint8Array(await response.arrayBuffer());
            const ascii = (from, to) => String.fromCharCode(...bytes.slice(from, to));
            let format = 'unknown';
            if (bytes[0] === 0xFF && bytes[1] === 0xD8) format = 'jpeg';
            else if (ascii(1, 4) === 'PNG') format = 'png';
            else if (ascii(0, 4) === 'RIFF' && ascii(8, 12) === 'WEBP') format = 'webp';
            return {
                status: response.status,
                contentType: response.headers.get('content-type') ?? '',
                format,
            };
        }
        JS);
}
