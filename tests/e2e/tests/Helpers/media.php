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
