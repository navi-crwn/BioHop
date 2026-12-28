<?php

use App\Models\User;
use Hop\Bio\Models\BioClick;
use Hop\Bio\Models\BioPage;
use Illuminate\Support\Defer\DeferredCallbackCollection;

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

/** Adds clicks to a block's log, as many as asked for, a whole insert at a time. */
function clicksOn(int $blockId, int $n, array $row): void
{
    foreach (array_chunk(array_fill(0, $n, $row + ['bio_link_id' => $blockId, 'clicked_at' => now(), 'country' => null, 'device' => 'desktop', 'browser' => 'Firefox', 'referrer' => null]), 200) as $rows) {
        BioClick::insert($rows);
    }
}

test('the lists count every click of the period, and their shares are of all of them', function () {
    $page = statPage(['view_count' => 6000]);
    $blocks = [];
    for ($i = 1; $i <= 12; $i++) {
        $blocks[] = $page->links()->create(['type' => 'link', 'title' => "Block {$i}", 'url' => 'https://example.com', 'order' => $i, 'is_active' => true, 'click_count' => 100]);
    }
    foreach (['AA', 'BB', 'CC', 'DD', 'EE', 'FF', 'GG', 'HH', 'II', 'JJ', 'KK', 'LL'] as $country) {
        clicksOn($blocks[0]->id, 100, ['country' => $country, 'referrer' => 'https://l.instagram.com/?u='.$country]);
    }
    clicksOn($blocks[1]->id, 2800, ['referrer' => 'https://www.google.com/', 'clicked_at' => now()->subDays(3)]);

    $view = $this->actingAs($page->user)->get("/bio/{$page->slug}/analytics?days=7")->assertOk();
    $stats = $view->viewData('stats');
    expect($stats['referrers']->all())->toBe([['label' => 'google.com', 'value' => 2800], ['label' => 'instagram.com', 'value' => 1200]])
        ->and(array_sum($stats['viewsChart']['data']))->toBe(4000)->and($stats['sources']->sum('value'))->toBe(4000);
    $shares = function (string $heading) use ($view) {
        preg_match('#'.$heading.'</h2>(.*?)</section>#s', $view->getContent(), $m);
        preg_match_all('#text-muted">(\d+)%<#', $m[1], $all);

        return array_unique($all[1]);
    };
    expect($shares('Top links'))->toBe(['8'])        // 100 of 1,200; ten rows are shown
        ->and($shares('Top countries'))->toBe(['3']); // 100 of 4,000
});

test('the chart and the lists are about the same days', function () {
    $this->travelTo('2026-12-20 15:00:00');
    $page = statPage();
    $block = $page->links()->create(['type' => 'link', 'title' => 'x', 'url' => 'https://example.com', 'order' => 1, 'is_active' => true]);
    clicksOn($block->id, 3, ['clicked_at' => now()->subDays(7)->addHour(), 'country' => 'DE']); // the day before the first bar
    clicksOn($block->id, 2, ['clicked_at' => now()->subDays(6)->startOfDay(), 'country' => 'DE']);
    $stats = $this->actingAs($page->user)->get("/bio/{$page->slug}/analytics?days=7")->assertOk()->viewData('stats');
    expect($stats['viewsChart']['data'])->toBe([2, 0, 0, 0, 0, 0, 0])->and((int) $stats['topCountries'][0]->clicks)->toBe(2);
});

test('numbers and the days of the week chart are written in the language of the page', function () {
    $page = statPage(['view_count' => 12345]);
    $this->actingAs($page->user)->withUnencryptedCookie('hop_lang', 'de');
    $this->travelTo('2026-12-23 12:00:00'); // a Wednesday
    expect($this->get("/bio/{$page->slug}/analytics")->assertOk()->getContent())->toContain('12.345')->not->toContain('12,345');
    expect($this->get('/bio')->assertOk()->getContent())->toContain('12.345')->toMatch('/title="23\. Dez\.? 2026: 0"/');
});

test('asking for the headers of a page or a link is not a visit', function () {
    $page = statPage();
    $page->links()->create(['type' => 'form', 'title' => 'f', 'order' => 2, 'is_active' => true, 'settings' => ['fields' => ['email' => true]]]); // never from the edge: counted here
    $block = $page->links()->create(['type' => 'link', 'title' => 'x', 'url' => 'https://example.com', 'order' => 1, 'is_active' => true]);
    $agent = ['HTTP_USER_AGENT' => 'Mozilla/5.0 (X11; Linux x86_64; rv:130.0) Gecko/20100101 Firefox/130.0'];
    $this->call('HEAD', '/b/'.$page->slug, [], [], [], $agent)->assertOk();
    $this->call('HEAD', '/b/click/'.$block->public_id, [], [], [], $agent)->assertRedirect('https://example.com');
    $this->app->make(DeferredCallbackCollection::class)->invoke();
    expect($page->fresh()->view_count)->toBe(0)->and($block->fresh()->click_count)->toBe(0)->and(BioClick::count())->toBe(0);
    $this->call('GET', '/b/'.$page->slug, [], [], [], $agent)->assertOk();
    $this->call('GET', '/b/click/'.$block->public_id, [], [], [], $agent)->assertRedirect('https://example.com');
    $this->app->make(DeferredCallbackCollection::class)->invoke();
    expect($page->fresh()->view_count)->toBe(1)->and($block->fresh()->click_count)->toBe(1);
});
