<?php

use App\Models\IpBan;
use App\Models\User;
use App\Support\ClientNetwork;
use App\Support\VisitorHash;
use Hop\Bio\Models\BioLead;
use Hop\Bio\Models\BioLink;
use Hop\Bio\Models\BioPage;
use Hop\Bio\Models\BioPollVote;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;

beforeEach(fn () => config(['services.turnstile.secret' => null, 'services.turnstile.site_key' => null]));

function networkBlock(string $slug, string $type, array $settings): BioLink
{
    $page = BioPage::create(['user_id' => User::factory()->create()->id, 'slug' => $slug, 'title' => 'Net', 'is_published' => true]);

    return BioLink::create(['bio_page_id' => $page->id, 'type' => $type, 'title' => 'Block', 'order' => 0, 'is_active' => true, 'settings' => $settings]);
}

function sendEntry($test, BioLink $form, string $ip, int $i)
{
    return $test->withServerVariables(['REMOTE_ADDR' => $ip])->post(route('bio.public.form', $form->public_id), ['name' => 'N'.$i, 'email' => "n{$i}@example.com", 'consent' => '1']);
}

test('an IPv6 connection is its /64, an IPv4 address is itself, also written the IPv6 way', function (string $ip, string $key) {
    expect(ClientNetwork::key($ip))->toBe($key);
})->with([
    ['203.0.113.9', '203.0.113.9'],
    ['::ffff:203.0.113.9', '203.0.113.9'],
    ['::FFFF:cb00:7109', '203.0.113.9'],
    ['2001:db8:1:2::1', '2001:db8:1:2::/64'],
    ['2001:0DB8:0001:0002:ffff:0:0:9', '2001:db8:1:2::/64'],
    ['2001:db8:1:2::/64', '2001:db8:1:2::/64'],
    ['20010db800010002/64', '2001:db8:1:2::/64'],
    ['2001:db8:1:3::1', '2001:db8:1:3::/64'],
    ['2001:db8::1', '2001:db8::/64'],
    ['', ''],
    ['not an address', 'not an address'],
]);

test('counters of IPv4 visitors keep their place, and no address is readable in a counter', function () {
    expect(ClientNetwork::hash('203.0.113.9'))->toBe(VisitorHash::make('203.0.113.9'))
        ->and(ClientNetwork::hash('2001:db8:1:2::1'))->toBe(ClientNetwork::hash('2001:db8:1:2:aaaa::7'))->toHaveLength(40)
        ->not->toBe(ClientNetwork::hash('2001:db8:1:3::1'));
});

test('a ban holds for the whole /64, however it is written, and for nobody else', function (string $stored) {
    BioPage::create(['user_id' => User::factory()->create()->id, 'slug' => 'banned', 'title' => 'B', 'is_published' => true]);
    IpBan::create(['ip_address' => $stored]);

    $this->withServerVariables(['REMOTE_ADDR' => '2001:db8:1:2:aaaa:bbbb:cccc:1'])->get('/b/banned')->assertForbidden();
    $this->withServerVariables(['REMOTE_ADDR' => '2001:db8:1:2::ffff'])->get('/b/banned')->assertForbidden();
    $this->withServerVariables(['REMOTE_ADDR' => '2001:db8:1:20::1'])->get('/b/banned')->assertOk();
    $this->withServerVariables(['REMOTE_ADDR' => '2001:db8:1:3::1'])->get('/b/banned')->assertOk();
    $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.9'])->get('/b/banned')->assertOk();
})->with(['2001:db8:1:2:9:9:9:9', '2001:db8:1:2::/64', '2001:db8:1:2::', '20010db800010002/64', '2001:0db8:0001:0002:0009:0009:0009:0009']);

test('an IPv4 ban works as before, also for the same address written the IPv6 way', function () {
    BioPage::create(['user_id' => User::factory()->create()->id, 'slug' => 'banned', 'title' => 'B', 'is_published' => true]);
    IpBan::create(['ip_address' => '203.0.113.9']);
    $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.9'])->get('/b/banned')->assertForbidden();
    $this->withServerVariables(['REMOTE_ADDR' => '::ffff:203.0.113.9'])->get('/b/banned')->assertForbidden();
    $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.10'])->get('/b/banned')->assertOk();
});

test('a lapsed ban in a /64 does not hide one that still holds', function () {
    BioPage::create(['user_id' => User::factory()->create()->id, 'slug' => 'banned', 'title' => 'B', 'is_published' => true]);
    IpBan::create(['ip_address' => '2001:db8:1:2::5', 'expires_at' => now()->subDay()]);
    IpBan::create(['ip_address' => '2001:db8:1:2::6', 'expires_at' => now()->addDay()]);
    $this->withServerVariables(['REMOTE_ADDR' => '2001:db8:1:2::7'])->get('/b/banned')->assertForbidden();

    IpBan::where('ip_address', '2001:db8:1:2::6')->update(['expires_at' => now()->subMinute()]);
    Cache::flush();
    $this->withServerVariables(['REMOTE_ADDR' => '2001:db8:1:2::7'])->get('/b/banned')->assertOk();
});

test('page password tries are counted for the /64', function () {
    BioPage::create(['user_id' => User::factory()->create()->id, 'slug' => 'guess', 'title' => 'G', 'is_published' => true, 'password_enabled' => true, 'password' => bcrypt('right-one')]);
    foreach (range(1, 10) as $i) {
        $this->withServerVariables(['REMOTE_ADDR' => "2001:db8:1:2::{$i}"])->post('/b/guess', ['password' => 'wrong'])->assertSee('That password is not right.');
    }
    $this->withServerVariables(['REMOTE_ADDR' => '2001:db8:1:2::99'])->post('/b/guess', ['password' => 'right-one'])->assertSee('Too many attempts');
    $this->withServerVariables(['REMOTE_ADDR' => '2001:db8:1:3::1'])->post('/b/guess', ['password' => 'right-one'])->assertStatus(303);
});

test('a plain throttle counts the /64 of a visitor who is not signed in', function () {
    foreach (range(1, 60) as $i) {
        $this->withServerVariables(['REMOTE_ADDR' => '2001:db8:1:2::'.dechex($i)])->getJson('/check-slug-public?slug=free'.$i)->assertOk();
    }
    $this->withServerVariables(['REMOTE_ADDR' => '2001:db8:1:2::ffff'])->getJson('/check-slug-public?slug=more')->assertStatus(429);
    $this->withServerVariables(['REMOTE_ADDR' => '2001:db8:1:3::1'])->getJson('/check-slug-public?slug=more')->assertOk();
});

test('abuse reports are limited for the /64 and keep the full address for the admin', function () {
    foreach (range(1, 4) as $i) {
        $this->withServerVariables(['REMOTE_ADDR' => "2001:db8:1:2::{$i}"])->post('/report-abuse', ['slug' => 'x', 'email' => 'r@example.com', 'reason' => 'This page is a scam page']);
    }
    expect(DB::table('abuse_reports')->pluck('ip_address')->all())->toBe(['2001:db8:1:2::1', '2001:db8:1:2::2', '2001:db8:1:2::3']);
});

test('no two throttles share a counter by accident: every one has a name', function () {
    $bare = collect(Route::getRoutes()->getRoutes())->flatMap(fn ($r) => collect($r->gatherMiddleware())
        ->filter(fn ($m) => is_string($m) && preg_match('/^throttle:\d+(,\d+)?$/', $m))->map(fn ($m) => $r->uri().' '.$m))->values()->all();
    expect($bare)->toBe([]);
});

test('reordering blocks does not use up the tries of an import', function () {
    $user = User::factory()->create();
    $page = BioPage::create(['user_id' => $user->id, 'slug' => 'counter', 'title' => 'C', 'is_published' => true]);
    $block = BioLink::create(['bio_page_id' => $page->id, 'type' => 'link', 'title' => 'x', 'url' => 'https://example.com', 'order' => 0]);
    foreach (range(1, 7) as $i) {
        $this->actingAs($user)->postJson('/bio/counter/links/reorder', ['links' => [['id' => $block->id, 'order' => 0]]])->assertOk();
    }
    $this->postJson('/bio/import', [])->assertStatus(422);
});

test('votes and form entries are counted per page', function () {
    $one = networkBlock('pollone', 'poll', ['options' => [['text' => 'A'], ['text' => 'B']]]);
    $two = networkBlock('polltwo', 'poll', ['options' => [['text' => 'A'], ['text' => 'B']]]);
    foreach (range(1, 20) as $i) {
        $this->post(route('bio.public.poll', $one->public_id), ['option' => 0])->assertStatus(303);
    }
    $this->post(route('bio.public.poll', $one->public_id), ['option' => 0])->assertStatus(429);
    $this->post(route('bio.public.poll', $two->public_id), ['option' => 0])->assertStatus(303);
    $form = networkBlock('formone', 'form', []);
    sendEntry($this, $form, '127.0.0.1', 1)->assertSessionHas('form_sent');
});

test('a new browser name gives one network a daily share of votes, not an endless supply', function () {
    $poll = networkBlock('pollua', 'poll', ['options' => [['text' => 'A'], ['text' => 'B']]]);
    foreach (range(1, 130) as $i) {
        $this->travel(31)->seconds();
        $this->withHeader('User-Agent', "Mozilla/5.0 (X11; Linux x86_64) Chrome/{$i}.0 Safari/537.36")->withServerVariables(['REMOTE_ADDR' => '2001:db8:1:2::'.dechex($i)])
            ->post(route('bio.public.poll', $poll->public_id), ['option' => 0]);
    }
    expect(BioPollVote::count())->toBe(100);
    $this->travel(1)->days();
    $this->post(route('bio.public.poll', $poll->public_id), ['option' => 0]);
    expect(BioPollVote::count())->toBe(101);
});

test('the poll says why a vote was not taken', function () {
    $poll = networkBlock('pollfull', 'poll', ['options' => [['text' => 'A'], ['text' => 'B']]]);
    foreach (range(1, 100) as $i) {
        RateLimiter::hit('bio-poll-day:'.$poll->id.':'.ClientNetwork::hash('127.0.0.1'), 86400);
    }
    $this->followingRedirects()->post(route('bio.public.poll', $poll->public_id), ['option' => 0])->assertSee('Too many attempts. Try again later.');
    expect(BioPollVote::count())->toBe(0);
});

test('a phone that voted from a full IPv6 address before still counts as having voted', function () {
    $poll = networkBlock('pollold', 'poll', ['options' => [['text' => 'A'], ['text' => 'B']]]);
    $ua = 'Mozilla/5.0 (X11; Linux x86_64) Chrome/140.0 Safari/537.36';
    BioPollVote::create(['bio_link_id' => $poll->id, 'option_index' => 1, 'voter_hash' => substr(hash_hmac('sha256', '2001:db8:1:2::1|'.$ua, (string) config('app.key')), 0, 40)]);
    $this->withHeader('User-Agent', $ua)->withServerVariables(['REMOTE_ADDR' => '2001:db8:1:2::1'])->post(route('bio.public.poll', $poll->public_id), ['option' => 0]);
    expect(BioPollVote::count())->toBe(1);
    $this->get('/b/pollold')->assertSee('is-mine', false);
});

test('one network cannot fill a form: 50 entries a day, from any address in its /64', function () {
    $form = networkBlock('formfill', 'form', []);
    foreach (range(1, 70) as $i) {
        $this->travel(3)->minutes();
        sendEntry($this, $form, '2001:db8:1:2::'.dechex($i), $i);
    }
    expect(BioLead::count())->toBe(50);
    sendEntry($this, $form, '203.0.113.9', 99)->assertSessionHas('form_sent');
    expect(BioLead::count())->toBe(51);
});

test('the owner is told when a form is full', function () {
    $form = networkBlock('formfull', 'form', []);
    $this->actingAs($form->bioPage->user)->get('/bio/manage')->assertOk()->assertDontSee('This form is full');
    BioLead::insert(array_fill(0, 5000, ['bio_link_id' => $form->id, 'email' => 'a@example.com', 'created_at' => now()]));
    $this->get('/bio/manage')->assertOk()->assertSee('This form is full');
});
