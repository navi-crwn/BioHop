<?php

use App\Models\User;
use Hop\Bio\Models\BioPage;

/*
| Anything added after a bio page's address (hel.ink/b/kopi/x) is not that page: a plain 404 whose title and heading
| agree ("Page not found"), never the page, never an error page. /qr and the manifest still work.
*/

function extraPathPage(): BioPage
{
    return BioPage::create(['user_id' => User::factory()->create()->id, 'slug' => 'kopisenja', 'title' => 'Kopi Senja', 'is_published' => true]);
}

test('the page itself opens', function () {
    extraPathPage();

    $this->get('/b/kopisenja')->assertOk()->assertSee('Kopi Senja');
});

test('any path after the page is a clean "Page not found"', function (string $path) {
    extraPathPage();

    $html = $this->get($path)->assertNotFound()->getContent();
    expect($html)->toMatch('#<title>Page not found#')
        ->toMatch('#<h2[^>]*>\s*Page not found\s*</h2>#')
        ->not->toContain('Link not found')
        ->not->toContain('Kopi Senja');
})->with(['/b/kopisenja/x', '/b/kopisenja/x/y', '/b/kopisenja/qr/extra', '/b/kopisenja/view', '/b/nosuchpage/x']);

test('a post after the page is a 404 too, and the view beacon still answers', function () {
    extraPathPage();

    $this->post('/b/kopisenja/anything', ['password' => 'x'])->assertNotFound();
    expect($this->post('/b/kopisenja/view')->status())->not->toBe(404);
});

test('the page QR code and manifest still work', function () {
    extraPathPage();

    $this->get('/b/kopisenja/qr')->assertOk();
    $this->get('/b/kopisenja/manifest.webmanifest')->assertOk();
});

test('the dashboard 404 says "Page not found", like its title', function () {
    $html = $this->get('/no-such-dashboard-page')->assertNotFound()->getContent();
    expect($html)->toMatch('#<title>Page not found#')->toMatch('#<h1[^>]*>Page not found</h1>#')->not->toContain('Link not found');
});
