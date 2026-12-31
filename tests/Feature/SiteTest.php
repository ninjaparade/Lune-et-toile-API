<?php

it('says cribbage is coming soon until its App Store link is set, without borrowing the chess one', function () {
    config(['etoile.site.app_store_url' => 'https://apps.apple.com/ca/app/id6834863329', 'etoile.site.cribbage_app_store_url' => null]);

    $this->get('/cribbage')->assertOk()->assertSee('Coming soon to the App Store')->assertDontSee('id6834863329');
    $this->get('/')->assertOk()->assertSee('id6834863329')->assertSee('Coming soon');
});

it('links each game to its own App Store page once set', function () {
    config(['etoile.site.app_store_url' => 'https://apps.apple.com/ca/app/id6834863329', 'etoile.site.cribbage_app_store_url' => 'https://apps.apple.com/ca/app/id6852884589']);

    $this->get('/cribbage')->assertOk()->assertSee('id6852884589')->assertSee('Out now')->assertDontSee('Coming soon');
    $this->get('/chess')->assertOk()->assertSee('id6834863329')->assertDontSee('id6852884589');
    $this->get('/')->assertOk()->assertSee('id6834863329')->assertSee('id6852884589')->assertDontSee('Coming soon');
});
