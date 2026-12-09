<?php

it('lists posts in admin', function () {
    loginAsSuperadmin()
        ->click('#menu-posts')
        ->assertPresent('.wp-list-table')
        ->screenshot(fullPage: true);
});

it('allows creating a new post', function () {
    createPost('Test Post');
});
