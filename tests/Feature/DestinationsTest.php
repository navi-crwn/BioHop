<?php

use App\Bio\SafetyAdapter;
use App\Models\AbuseFlag;
use App\Models\BioFlagScope;
use App\Models\User;
use App\Support\Moderation;
use Hop\Bio\Models\BioLink;
use Hop\Bio\Models\BioPage;
use Hop\Safety\LinkSafety;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

const EVIL = 'https://evil-shop.example/win';

function blacklist(string $domain = 'evil-shop.example'): void
{
    DB::table('domain_blacklist')->insert(['domain' => $domain, 'created_at' => now(), 'updated_at' => now()]);
    app(LinkSafety::class)->forgetBlacklist();
}

// abuse:scan asks the hub to suspend an account; no test here reaches a network.
beforeEach(fn () => Http::fake(['*' => Http::response([], 404)]));

/** Every place in a block that can send a visitor somewhere. */
dataset('block places', [
    'main address' => [['type' => 'link', 'url' => EVIL]],
    'embed next to a good address' => [['type' => 'video', 'url' => 'https://example.com/v', 'embed_url' => EVIL]],
    'link rule' => [['type' => 'link', 'url' => 'https://example.com', 'settings' => ['rules' => [['url' => 'https://example.com/a'], ['url' => EVIL, 'device' => 'mobile']]]]],
    'App Store' => [['type' => 'app', 'settings' => ['web' => 'https://example.com', 'ios' => EVIL]]],
    'Google Play' => [['type' => 'app', 'settings' => ['web' => 'https://example.com', 'android' => EVIL]]],
    'app website' => [['type' => 'app', 'settings' => ['web' => EVIL]]],
    'product variant' => [['type' => 'product', 'url' => 'https://example.com', 'settings' => ['variants' => [['name' => 'M', 'url' => EVIL]]]]],
    'link in a text' => [['type' => 'text', 'content' => 'See <a href="'.EVIL.'">this</a>']],
    'link in a text, written with entities' => [['type' => 'text', 'content' => 'See &lt;a href=&quot;'.EVIL.'&quot;&gt;this&lt;/a&gt;']],
    'link in an HTML block' => [['type' => 'html', 'html_content' => "<p><a class='x' href='//evil-shop.example/win'>this</a></p>"]],
]);

dataset('page places', [
    'social link' => [['social_links' => [['platform' => 'website', 'value' => EVIL, 'enabled' => true]]]],
    'social link in the old form' => [['social_links' => [['platform' => 'website', 'url' => EVIL]]]],
    'floating button' => [['fab_type' => 'custom', 'fab_url' => EVIL]],
    'address while unpublished' => [['fallback_url' => EVIL]],
    'footer' => [['footer_url' => EVIL]],
]);

test('a blocked address is refused in every place of a block', function (array $block) {
    $page = indexablePage(User::factory()->create(), 'placeblock');
    blacklist();
    $this->actingAs($page->user)->postJson('/bio/placeblock/links', $block + ['title' => 'x'])->assertStatus(422);
    $old = $page->links()->first();
    $this->putJson("/bio/placeblock/links/{$old->id}", $block)->assertStatus(422);
})->with('block places');

test('the scan finds an address that was blocked later, in every place of a block', function (array $block) {
    $page = indexablePage(User::factory()->create(), 'placescan');
    $bad = BioLink::create($block + ['bio_page_id' => $page->id, 'title' => 'x', 'order' => 9, 'is_active' => true]);
    $this->artisan('abuse:scan --full')->assertSuccessful();
    expect($bad->fresh()->is_active)->toBeTrue();
    blacklist();
    $this->artisan('abuse:scan --full')->assertSuccessful();
    expect($bad->fresh()->is_active)->toBeFalse()->and($page->links()->where('is_active', true)->count())->toBe(3)
        ->and(AbuseFlag::where('subject_id', $bad->id)->value('summary'))->toContain('evil-shop.example');
})->with('block places');

test('a blocked address is refused in every place of a page', function (array $fields) {
    $page = indexablePage(User::factory()->create(), 'placepage');
    blacklist();
    $this->actingAs($page->user)->putJson('/bio/placepage', $fields)->assertStatus(422);
})->with(['social link' => [['social_links' => [['platform' => 'website', 'value' => EVIL, 'enabled' => true]]]], 'floating button' => [['fab_type' => 'custom', 'fab_url' => EVIL]], 'address while unpublished' => [['fallback_url' => EVIL]], 'footer' => [['footer_url' => EVIL]]]);

test('the scan finds an address that was blocked later, in every place of a page', function (array $fields) {
    $page = indexablePage(User::factory()->create(), 'pagescan', $fields);
    $this->artisan('abuse:scan --full')->assertSuccessful();
    expect($page->fresh()->is_published)->toBeTrue();
    blacklist();
    $this->artisan('abuse:scan --full')->assertSuccessful();
    expect($page->fresh()->is_published)->toBeFalse();
})->with('page places');

test('a draft that sends its visitors to a blocked address stops doing so', function () {
    indexablePage(User::factory()->create(), 'draftfall', ['is_published' => false, 'fallback_url' => EVIL]);
    $this->get('/b/draftfall')->assertRedirect(EVIL);
    blacklist();
    $this->artisan('abuse:scan --full')->assertSuccessful();
    $this->artisan('abuse:scan --full')->assertSuccessful();
    $this->get('/b/draftfall')->assertNotFound();
    expect(AbuseFlag::where('subject_type', 'bio_page')->count())->toBe(1);
});

test('uploaded files, code samples and many harmless addresses are no finding', function () {
    $page = indexablePage(User::factory()->create(), 'harmless');
    $block = BioLink::create(['bio_page_id' => $page->id, 'type' => 'product', 'title' => 'x', 'url' => 'https://example.com', 'order' => 5, 'is_active' => true, 'settings' => ['variants' => [
        ['name' => 'A', 'url' => 'https://shop.xyz/a'], ['name' => 'B', 'url' => 'https://bit.ly/b'], ['name' => 'C', 'url' => 'https://mega.nz/c'], ['name' => 'D', 'url' => 'http://192.0.2.1/d'], ['name' => 'E', 'url' => 'https://other.top/e'],
    ]]]);
    $code = BioLink::create(['bio_page_id' => $page->id, 'type' => 'code', 'title' => 'x', 'content' => '<a href="'.EVIL.'">', 'order' => 6, 'is_active' => true]);
    blacklist();
    $this->artisan('abuse:scan --full')->assertSuccessful();
    expect($block->fresh()->is_active)->toBeTrue()->and($code->fresh()->is_active)->toBeTrue()
        ->and((new BioLink(['type' => 'image', 'url' => '/storage/bio-images/a.webp']))->destinations())->toBe([]);
});

test('outside services are asked once per address and never more than the limit', function () {
    config(['bio.scan_remote_lookups' => 3]);
    $page = indexablePage(User::factory()->create(), 'remote', [], 0);
    foreach (range(1, 6) as $i) {
        BioLink::create(['bio_page_id' => $page->id, 'type' => 'link', 'title' => '', 'url' => 'https://same.example/', 'order' => $i, 'is_active' => true, 'settings' => ['rules' => [['url' => "https://r{$i}.example/"], ['url' => 'https://same.example/']]]]);
    }
    $asked = [];
    $spy = Mockery::mock(LinkSafety::class);
    $spy->shouldReceive('forgetBlacklist');
    $spy->shouldReceive('scheme')->andReturn('https');
    $spy->shouldReceive('host')->andReturnUsing(fn ($u) => parse_url((string) $u, PHP_URL_HOST));
    $spy->shouldReceive('assess')->andReturnUsing(function ($url, $text = '', $remote = false) use (&$asked) {
        $remote && $asked[] = $url;

        return ['score' => 0, 'signals' => []];
    });
    $this->app->instance(LinkSafety::class, $spy);
    $this->app->forgetInstance(SafetyAdapter::class);
    $this->artisan('abuse:scan --since=2h')->assertSuccessful();
    expect(array_values(array_unique($asked)))->toHaveCount(3)->and($asked)->toHaveCount(3);
    $asked = [];
    $this->artisan('abuse:scan --full')->assertSuccessful();
    expect($asked)->toBe([]);
});

// ---- dismissed findings ----

/** A block with a phishing word in its address, found and then given back by an admin. */
function dismissedBlock($test): BioLink
{
    $page = indexablePage(User::factory()->create(), 'dismissed');
    $block = BioLink::create(['bio_page_id' => $page->id, 'type' => 'link', 'title' => 'Shop', 'url' => 'https://example.com/verify-account', 'order' => 9, 'is_active' => true]);
    $test->artisan('abuse:scan --full')->assertSuccessful();
    expect($block->fresh()->is_active)->toBeFalse();
    Moderation::lift($block->fresh());
    expect($block->fresh()->is_active)->toBeTrue();

    return $block->fresh();
}

test('a dismissed finding is not raised again, also after a harmless change', function () {
    $block = dismissedBlock($this);
    $block->update(['title' => 'Our shop', 'settings' => ['rules' => [['url' => 'https://example.org/fine']]]]);
    $this->artisan('abuse:scan --full')->assertSuccessful();
    expect($block->fresh()->is_active)->toBeTrue()->and(AbuseFlag::where('subject_id', $block->id)->count())->toBe(1);
});

test('a dismissed finding does not cover another address with the same signal', function () {
    $block = dismissedBlock($this);
    $block->update(['url' => 'https://other.example/verify-account']);
    $this->artisan('abuse:scan --full')->assertSuccessful();
    expect($block->fresh()->is_active)->toBeFalse();
});

test('a dismissed finding does not cover an address added next to it, or another signal', function (array $change) {
    $block = dismissedBlock($this);
    $block->update($change);
    $this->artisan('abuse:scan --full')->assertSuccessful();
    expect($block->fresh()->is_active)->toBeFalse();
})->with([
    'rule' => [['settings' => ['rules' => [['url' => 'https://other.example/verify-account']]]]],
    'signal in the text' => [['title' => 'Slot gacor maxwin']],
]);

test('a dismissed finding never covers a blacklisted domain; the block goes off, the person is not suspended for it', function () {
    $page = indexablePage(User::factory()->create(), 'blackpage');
    $block = BioLink::create(['bio_page_id' => $page->id, 'type' => 'link', 'title' => 'Shop', 'url' => EVIL, 'order' => 9, 'is_active' => true]);
    AbuseFlag::create(['subject_type' => 'bio_link', 'subject_id' => $block->id, 'user_id' => $page->user_id, 'score' => 100, 'signals' => ['blacklisted'], 'action' => 'disabled', 'status' => 'dismissed', 'summary' => 'x']);
    blacklist();
    $this->artisan('abuse:scan --full')->assertSuccessful();
    expect($block->fresh()->is_active)->toBeFalse()->and($page->user->fresh()->isSuspended())->toBeFalse();
});

test('a finding dismissed before addresses were written down covers what is there now and nothing added later', function () {
    $page = indexablePage(User::factory()->create(), 'olddismiss');
    $block = BioLink::create(['bio_page_id' => $page->id, 'type' => 'link', 'title' => 'Shop', 'url' => 'https://example.com/verify-account', 'order' => 9, 'is_active' => true]);
    AbuseFlag::create(['subject_type' => 'bio_link', 'subject_id' => $block->id, 'user_id' => $page->user_id, 'score' => 80, 'signals' => ['phishing'], 'action' => 'disabled', 'status' => 'dismissed', 'summary' => 'x']);
    $this->artisan('abuse:scan --full')->assertSuccessful();
    expect($block->fresh()->is_active)->toBeTrue();
    $block->update(['url' => 'https://other.example/verify-account']);
    $this->artisan('abuse:scan --full')->assertSuccessful();
    expect($block->fresh()->is_active)->toBeFalse();
});

test('a weak finding is recorded once, and again only when something is added', function () {
    $page = indexablePage(User::factory()->create(), 'weakpage');
    $block = BioLink::create(['bio_page_id' => $page->id, 'type' => 'link', 'title' => 'Shop', 'url' => 'https://shop.xyz/a', 'order' => 9, 'is_active' => true]);
    foreach (range(1, 3) as $run) {
        $this->artisan('abuse:scan --full')->assertSuccessful();
        expect(AbuseFlag::where('subject_id', $block->id)->where('subject_type', 'bio_link')->count())->toBe(1);
    }
    $block->update(['settings' => ['rules' => [['url' => 'https://other.xyz/b']]]]);
    $this->artisan('abuse:scan --full')->assertSuccessful();
    expect(AbuseFlag::where('subject_id', $block->id)->where('subject_type', 'bio_link')->count())->toBe(2)->and($block->fresh()->is_active)->toBeTrue();
});

test('a page counts its text and addresses together, and a dismissed one is judged by what is new', function () {
    $page = indexablePage(User::factory()->create(), 'pagedismiss', ['footer_url' => 'https://example.com/verify-account']);
    $this->artisan('abuse:scan --full')->assertSuccessful();
    expect($page->fresh()->is_published)->toBeFalse();
    Moderation::lift($page->fresh());
    $page->fresh()->update(['bio' => 'New words', 'fallback_url' => 'https://example.org']);
    $this->artisan('abuse:scan --full')->assertSuccessful();
    expect($page->fresh()->is_published)->toBeTrue();
    $page->fresh()->update(['fab_type' => 'custom', 'fab_url' => 'https://other.example/secure-login']);
    $this->artisan('abuse:scan --full')->assertSuccessful();
    expect($page->fresh()->is_published)->toBeFalse();
});

test('a finding holds no address, only its hash, and a dry run writes nothing', function () {
    $block = dismissedBlock($this);
    expect(json_encode(BioFlagScope::all()))->not->toContain('example.com');
    BioFlagScope::query()->delete();
    $block->update(['url' => EVIL.'/verify-account']);
    $this->artisan('abuse:scan --full --dry-run')->assertSuccessful();
    expect(BioFlagScope::count())->toBe(0)->and($block->fresh()->is_active)->toBeTrue()->and(BioPage::count())->toBe(1);
});
