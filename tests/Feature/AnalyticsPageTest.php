<?php

use App\Models\User;
use Hop\Bio\Models\BioClick;
use Hop\Bio\Models\BioPage;

function statPage(array $attrs = []): BioPage
{
    return BioPage::create($attrs + ['user_id' => User::factory()->create()->id, 'slug' => 'stat'.uniqid(), 'title' => 'S', 'is_published' => true]);
}

test('the statistics say which numbers are for good and which are for the period', function () {
    $page = statPage(['view_count' => 5]);
    $block = $page->links()->create(['type' => 'link', 'title' => '', 'url' => 'https://example.com', 'order' => 1, 'is_active' => true, 'click_count' => 9]);
    BioClick::create(['bio_link_id' => $block->id, 'clicked_at' => now()->subDay(), 'country' => 'DE', 'device' => 'mobile', 'browser' => 'Firefox']);

    $html = $this->actingAs($page->user)->withUnencryptedCookie('hop_lang', 'de')->get("/bio/{$page->slug}/analytics?days=7")->assertOk()->getContent();
    $de = json_decode(file_get_contents(lang_path('de.json')), true);
    expect($html)->toContain(e(str_replace(':days', '7', $de['These numbers and the top links count since the page was made. The charts and lists below show the last :days days.'])))
        ->toContain('Deutschland')->not->toContain('>Germany<')
        ->toContain($de['Link']) // a block without a title is called by its kind
        ->toContain(preg_replace('#^https?://#', '', public_url('b/'.$page->slug)));
});

test('without clicks the device chart says so', function () {
    $page = statPage();
    $this->actingAs($page->user)->get("/bio/{$page->slug}/analytics")->assertOk()->assertDontSee('<canvas id="deviceChart">', false)->assertSee('No clicks in this period.');
});

test('the answer about trackers holds only for the trackers it was asked for', function () {
    $page = statPage(['google_analytics_id' => 'G-ABC123DEF4']);
    $page->links()->create(['type' => 'link', 'title' => 'x', 'url' => 'https://example.com', 'order' => 1, 'is_active' => true]);
    $key = function () use ($page) {
        preg_match("/helink-trackers:' \\+ ('[^']+')/", $this->get('/b/'.$page->slug)->assertOk()->getContent(), $m);

        return $m[1];
    };
    $first = $key();
    expect($key())->toBe($first);
    $page->update(['facebook_pixel_id' => '123456789012345']);
    expect($key())->not->toBe($first);
});

test('the wizard previews the name a link will really get', function () {
    $hosts = BioPageControllerHosts();
    expect($hosts['youtu.be'])->toBe('YouTube')->and($hosts['x.com'])->toBe('X (Twitter)')->and($hosts)->not->toHaveKey('');
    $js = file_get_contents(base_path('packages/bio/resources/views/create-wizard.blade.php'));
    // it used to take the first platform whose example held the first letters of the address: a.example.com was "Instagram"
    expect($js)->not->toContain('placeholder.includes(')->toContain("h.endsWith('.' + k)");
});

function BioPageControllerHosts(): array
{
    $html = test()->actingAs(User::factory()->create())->get('/bio/create')->assertOk()->getContent();
    preg_match('#<script type="application/json" id="bio-wizard-config">(.*?)</script>#s', $html, $m);

    return json_decode($m[1], true)['hosts'];
}

test('a refusal for too many requests is said in the language of the page, with the wait', function () {
    $page = statPage();
    $block = $page->links()->create(['type' => 'link', 'title' => 'x', 'url' => 'https://example.com', 'order' => 1, 'is_active' => true]);
    $this->actingAs($page->user)->withUnencryptedCookie('hop_lang', 'id')->withCredentials();
    for ($i = 0; $i < 20; $i++) {
        $this->postJson("/bio/{$page->slug}/links/fetch-meta", ['url' => 'nothing'])->assertStatus(422);
    }
    $answer = $this->postJson("/bio/{$page->slug}/links/fetch-meta", ['url' => 'nothing'])->assertStatus(429);
    expect($answer->json('message'))->toStartWith('Terlalu banyak permintaan')->toMatch('/\\d+ detik/')->and((int) $answer->headers->get('Retry-After'))->toBeGreaterThan(0);
});

test('the page lets an allowed Google Analytics reach its regional addresses', function () {
    $page = statPage(['google_analytics_id' => 'G-ABC123DEF4']);
    preg_match('/connect-src ([^;]+)/', $this->get('/b/'.$page->slug)->assertOk()->headers->get('Content-Security-Policy'), $m);
    expect(explode(' ', $m[1]))->toContain('https://*.google-analytics.com', 'https://*.analytics.google.com', 'https://*.googletagmanager.com');
});

test('the PixelHop button stays after a refusal that passes by itself', function () {
    expect(file_get_contents(resource_path('js/editor.js')))->toContain('if (![404, 419, 429].includes(res.status)) this.pixelhop.unavailable = true;');
});
