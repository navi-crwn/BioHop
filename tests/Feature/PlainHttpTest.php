<?php

/*
| An own server on a home network has no https. A policy that turns every address into https left the pages there
| without styles and scripts.
*/

use App\Providers\AppServiceProvider;

test('https is only asked for where there is https', function (string $appUrl, string $address, bool $upgrade) {
    config(['app.url' => $appUrl]);
    $policy = $this->get($address)->assertOk()->headers->get('Content-Security-Policy');

    expect(str_contains($policy, 'upgrade-insecure-requests'))->toBe($upgrade)
        ->and($policy)->toContain("object-src 'none'");
})->with([
    'home network' => ['http://192.168.1.20:8002', 'http://192.168.1.20:8002/help', false],
    'https' => ['https://bio.example.com', 'https://bio.example.com/help', true],
    // Behind a proxy that does not pass the scheme on, APP_URL still says it.
    'https at the proxy only' => ['https://bio.example.com', 'http://bio.example.com/help', true],
]);

test('in production, links and redirects follow the scheme of APP_URL', function (string $appUrl) {
    config(['app.env' => 'production', 'app.url' => $appUrl]);
    (new AppServiceProvider(app()))->boot();

    expect(route('home'))->toStartWith($appUrl)->and(asset('build/app.css'))->toStartWith($appUrl);
})->with(['http://192.168.1.20:8002', 'https://bio.example.com']);
