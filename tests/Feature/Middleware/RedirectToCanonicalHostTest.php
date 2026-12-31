<?php

beforeEach(function () {
    $this->withoutVite();

    config(['app.url' => 'https://example.test']);
});

test('subdomain page requests are redirected to the canonical host with path and query', function (string $host) {
    $this->get("https://{$host}/morning-hub/guide?tab=one&page=2")
        ->assertMovedPermanently()
        ->assertHeader('Location', 'https://example.test/morning-hub/guide?tab=one&page=2');
})->with([
    'www' => 'www.example.test',
    'unknown subdomain' => 'mail1.example.test',
    'nested subdomain' => 'a.b.example.test',
]);

test('google login started on a subdomain is redirected before a session cookie is set', function () {
    $this->get('https://www.example.test/auth/google')
        ->assertMovedPermanently()
        ->assertHeader('Location', 'https://example.test/auth/google')
        ->assertCookieMissing(config('session.cookie'));
});

test('hosts that are not subdomains of the canonical host are served normally', function (string $host) {
    $this->get("https://{$host}/")->assertSuccessful();
})->with([
    'canonical host' => 'example.test',
    'unrelated host' => 'other.test',
    'host with the canonical name as a suffix' => 'notexample.test',
    'ip address' => '203.0.113.10',
]);

test('nothing is redirected when the app url has no host', function () {
    config(['app.url' => '']);

    $this->get('https://www.example.test/')->assertSuccessful();
});
