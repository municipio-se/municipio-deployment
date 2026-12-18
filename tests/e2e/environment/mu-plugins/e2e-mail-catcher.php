<?php

/*
Plugin Name:    E2E mail catcher
Description:    Test environment only: keeps outgoing mail instead of sending it, for the e2e tests to read.
*/

/*
 * Mounted into the container by tests/e2e/environment/docker-compose.yml.
 * It is not part of the image and must never be: anyone who can reach the
 * site can read the caught mail, including password reset links.
 *
 * wp_mail() is answered as sent, and the last messages are kept in a network
 * option. Tests read the newest message to an address with
 *   GET /wp-json/e2e/v1/mail?to=<address>
 * which answers 404 when there is none. See caughtMailTo() in
 * tests/Helpers/mail.php.
 */

const E2E_MAIL_CATCHER_OPTION = 'e2e_mail_catcher';
const E2E_MAIL_CATCHER_KEEP = 20;

add_filter('pre_wp_mail', function ($return, $atts) {
    $to = is_array($atts['to']) ? $atts['to'] : explode(',', (string) $atts['to']);

    $messages = get_site_option(E2E_MAIL_CATCHER_OPTION, []);
    $messages[] = [
        'to' => array_map('trim', $to),
        'subject' => (string) $atts['subject'],
        'message' => (string) $atts['message'],
        'time' => microtime(true),
    ];
    update_site_option(E2E_MAIL_CATCHER_OPTION, array_slice($messages, -E2E_MAIL_CATCHER_KEEP));

    return true;
}, 10, 2);

add_action('rest_api_init', function () {
    register_rest_route('e2e/v1', '/mail', [
        'methods' => 'GET',
        'permission_callback' => '__return_true',
        'args' => [
            'to' => ['required' => true, 'type' => 'string'],
        ],
        'callback' => function (WP_REST_Request $request) {
            $to = strtolower($request->get_param('to'));
            $messages = array_reverse(get_site_option(E2E_MAIL_CATCHER_OPTION, []));

            foreach ($messages as $message) {
                if (in_array($to, array_map('strtolower', $message['to']), true)) {
                    return rest_ensure_response($message);
                }
            }

            return new WP_Error('e2e_no_mail', "No mail to {$to}.", ['status' => 404]);
        },
    ]);
});
