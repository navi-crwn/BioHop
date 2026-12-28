<?php

/* A file that is the same for everybody sets no cookie: a cache in between could hand it to somebody else, and every request would write a session. */

use App\Models\User;
use Hop\Bio\Models\BioLink;
use Hop\Bio\Models\BioPage;

test('images, health checks and files for robots set no cookie', function (string $path) {
    $page = BioPage::create(['user_id' => User::factory()->create()->id, 'slug' => 'kopi', 'title' => 'Kopi', 'is_published' => true]);
    // A form on the page needs a session on the page itself, not on its files.
    BioLink::create(['bio_page_id' => $page->id, 'type' => 'form', 'title' => 'Join', 'order' => 0, 'is_active' => true]);
    $member = User::factory()->create(['email_verified_at' => now()]);

    expect($this->get('/b/kopi')->headers->getCookies())->not->toBe([]);
    foreach ([null, $member] as $visitor) {
        $visitor && $this->actingAs($visitor);
        $answer = $this->get($path);
        expect($answer->getStatusCode())->toBe(200)->and($answer->headers->getCookies())->toBe([]);
    }
    $this->withUnencryptedCookie(config('session.cookie'), 'x')->get($path);
    expect($this->get($path)->headers->getCookies())->toBe([]);
})->with(['/brand/logo.svg', '/brand/aaaaaaaa/favicon.svg', '/up', '/robots.txt', '/sitemap.xml', '/b/kopi/manifest.webmanifest', '/b/kopi/qr']);

test('a file that does not exist is still a plain "not found"', function () {
    $this->get('/brand/missing.svg')->assertNotFound();
    $this->get('/b/nobody/qr')->assertNotFound();
});
