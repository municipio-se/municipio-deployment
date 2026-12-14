<?php

it('renders the homepage without JavaScript errors', function () {
    visit(siteUrl('/'))
        ->assertPresent('#main-content')
        ->assertPresent('#site-footer')
        ->assertNoJavaScriptErrors();
});
