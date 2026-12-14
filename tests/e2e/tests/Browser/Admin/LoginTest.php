<?php

it('shows the WordPress login form', function () {
    visit(siteUrl('/wp/wp-login.php'))
        ->assertPresent('#loginform')
        ->assertVisible('#user_login')
        ->assertVisible('#user_pass');
});

it('allows logging in', function () {
    loginAsSuperadmin()
        ->assertPresent('#wpadminbar');
});
