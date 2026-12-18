<?php

/*
 * Resetting a forgotten password: "Lost your password?", the link in the
 * mail, and a new password, on the main site and on a subsite.
 *
 * In a multisite, WordPress points the forms and the link at the network's
 * URL instead of the site's. They must still reach WordPress core in /wp/:
 * a form posted to /wp-login.php in the document root is redirected and
 * loses its data (wp-content/mu-plugins/network-site-url-core-dir.php).
 *
 * The new password is checked by logging in on the main site, as the
 * subsite's own login page uses https, which the clean environment doesn't
 * serve. Users are shared by the whole network.
 */

beforeEach(function () {
    requireMailCatcher();
});

it('resets a forgotten password', function (string $site) {
    $lostPasswordPath = match ($site) {
        'main site' => '/wp/wp-login.php?action=lostpassword',
        'subsite' => subsitePath() . 'wp-login.php?action=lostpassword',
    };
    $password = 'E2e-' . bin2hex(random_bytes(12));
    $previousMail = lastMailTo(E2E_RESET_USER_EMAIL);

    visit(siteUrl($lostPasswordPath))
        ->fill('#user_login', E2E_RESET_USER)
        ->click('#wp-submit')
        ->assertQueryStringHas('checkemail', 'confirm');

    $link = passwordResetLink(waitForMailTo(E2E_RESET_USER_EMAIL, $previousMail));

    // WordPress fetches a generated password after the page has loaded and
    // puts it in the field, replacing one typed earlier. Wait for it first.
    waitUntil(visit($link)->assertPresent('#resetpassform'), "document.querySelector('#pass1').value !== ''")
        ->fill('#pass1', $password)
        ->click('#wp-submit')
        ->assertPresent('.message.reset-pass')
        ->assertNotPresent('#resetpassform');

    visit(siteUrl('/wp/wp-login.php'))
        ->fill('#user_login', E2E_RESET_USER)
        ->fill('#user_pass', $password)
        ->click('#wp-submit')
        // Municipio sends a subscriber to the front page, without the admin bar.
        ->assertPathIsNot('/wp/wp-login.php')
        ->assertPresent('body.logged-in');
})->with(['main site', 'subsite']);
