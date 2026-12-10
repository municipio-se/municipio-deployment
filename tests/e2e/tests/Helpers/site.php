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
