<?php

/*
 * Helpers for addressing the site under test.
 */

/**
 * Read a required setting from the environment. Defaults live in phpunit.xml.
 */
function requireEnv(string $name): string
{
    $value = getenv($name);

    if ($value === false || $value === '') {
        throw new RuntimeException("Environment variable {$name} is not set.");
    }

    return $value;
}

/**
 * Build an absolute URL to the site under test (E2E_BASE_URL).
 *
 * Always pass absolute URLs to visit(): relative paths make the browser plugin
 * start its own Laravel-oriented HTTP server instead of hitting WordPress.
 */
function siteUrl(string $path = '/'): string
{
    return rtrim(requireEnv('E2E_BASE_URL'), '/') . '/' . ltrim($path, '/');
}

/**
 * The path of the network's subsite (E2E_SUBSITE_PATH), e.g. "/subsite/".
 * Skips the test when it isn't set, as for a single site.
 */
function subsitePath(): string
{
    $path = getenv('E2E_SUBSITE_PATH');

    if ($path === false || $path === '') {
        test()->markTestSkipped('Needs a subsite (E2E_SUBSITE_PATH).');
    }

    return '/' . trim($path, '/') . '/';
}

/**
 * Wait until a JavaScript condition is true in the page, e.g. after a
 * debounced update. Fails when it isn't true within the timeout.
 *
 * Polls with short scripts: a single script that waits longer than the
 * browser timeout (tests/Pest.php) would be cut off.
 *
 * @param string $condition A JavaScript expression.
 */
function waitUntil($page, string $condition, int $timeoutMs = 10000)
{
    $script = "() => { try { return !!($condition); } catch (error) { return false; } }";
    $deadline = microtime(true) + $timeoutMs / 1000;

    do {
        if ($page->script($script) === true) {
            return $page;
        }

        usleep(200000);
    } while (microtime(true) < $deadline);

    throw new RuntimeException("Timed out after {$timeoutMs} ms waiting for: {$condition}");
}

/**
 * Wait until the page has finished loading. A click that opens a page
 * returns once the new page starts loading; a form on a page that is still
 * loading ignores a click on its submit button (seen with "Publish" in the
 * post editor, which runs JavaScript for seconds before it is loaded).
 */
function waitForPageLoad($page, int $timeoutMs = 30000)
{
    return waitUntil($page, "document.readyState === 'complete'", $timeoutMs);
}
