<?php

/*
 * Helpers for mail the site sends, as kept by the clean environment's mail
 * catcher (environment/mu-plugins/e2e-mail-catcher.php).
 */

/** The user for password reset tests, created by environment/seed.php. */
const E2E_RESET_USER = 'e2e-reset';
const E2E_RESET_USER_EMAIL = 'e2e-reset@example.com';

/**
 * Skip the test unless the site keeps its mail for the tests. Only the clean
 * environment (composer test:clean) does; it sets E2E_MAIL_CATCHER.
 */
function requireMailCatcher(): void
{
    if (getenv('E2E_MAIL_CATCHER') === false || getenv('E2E_MAIL_CATCHER') === '') {
        test()->markTestSkipped('Needs the mail catcher of the clean environment (composer test:clean).');
    }
}

/**
 * The newest mail to an address, or null when there is none.
 *
 * @return array{to: string[], subject: string, message: string, time: float}|null
 */
function lastMailTo(string $address): ?array
{
    $url = siteUrl('/wp-json/e2e/v1/mail?to=' . rawurlencode($address));
    $context = stream_context_create(['http' => ['ignore_errors' => true, 'timeout' => 10]]);
    $body = file_get_contents($url, false, $context);
    $status = (int) explode(' ', $http_response_header[0] ?? '')[1];

    if ($status === 404) {
        return null;
    }

    if ($status !== 200 || !is_array($mail = json_decode((string) $body, true))) {
        throw new RuntimeException("Could not read caught mail from {$url} (HTTP {$status}). Is the mail catcher mounted?");
    }

    return $mail;
}

/**
 * Wait for a mail to an address that is newer than $previous (the result of
 * lastMailTo() before the action that sends it), and return it.
 */
function waitForMailTo(string $address, ?array $previous, int $timeoutMs = 10000): array
{
    $deadline = microtime(true) + $timeoutMs / 1000;

    do {
        $mail = lastMailTo($address);

        if ($mail !== null && $mail['time'] !== ($previous['time'] ?? null)) {
            return $mail;
        }

        usleep(200000);
    } while (microtime(true) < $deadline);

    throw new RuntimeException("Timed out after {$timeoutMs} ms waiting for a mail to {$address}.");
}

/**
 * The password reset link (wp-login.php?action=rp...) in a mail.
 */
function passwordResetLink(array $mail): string
{
    if (!preg_match('#https?://[^\s<>]+action=rp[^\s<>]*#', $mail['message'], $match)) {
        throw new RuntimeException("No password reset link in the mail \"{$mail['subject']}\".");
    }

    return $match[0];
}
