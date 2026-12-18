<?php

/*
Plugin Name:    Network site URL core directory
Description:    Points core URLs from network_site_url() into /wp, where WordPress core is installed.
Version:        1.0
*/

/**
 * WordPress core is installed in /wp. In a multisite, network_site_url() builds
 * URLs from the network's domain and path, which never include /wp, so core
 * uses e.g. https://example.com/wp-login.php for:
 *
 * - the password reset link in the email,
 * - the action of the lost password and reset password forms.
 *
 * /wp-login.php in the document root only redirects to /wp/wp-login.php with a
 * 302, so the browser repeats a form POST as a GET without its data. The reset
 * key cookie is also only sent to /wp/wp-login.php. Password resets therefore
 * fail with "invalid key" and lost password requests never send an email.
 *
 * Only core paths (wp-*.php, wp-admin/ and wp-includes/) are changed.
 */
add_filter('network_site_url', function ($url, $path, $scheme) {
    if (!is_multisite()) {
        return $url;
    }

    $path = ltrim((string) $path, '/');

    if (!preg_match('#^wp-(admin/|includes/|[a-z0-9-]+\.php)#i', $path)) {
        return $url;
    }

    if (strpos($url, '/wp/' . $path) !== false) {
        return $url;
    }

    return substr($url, 0, strlen($url) - strlen($path)) . 'wp/' . $path;
}, 10, 3);
