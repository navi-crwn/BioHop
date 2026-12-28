<?php

use App\Models\User;
use Carbon\CarbonImmutable;
use Hop\Bio\Models\BioLink;
use Hop\Bio\Models\BioPage;

$GLOBALS['routedLinkCount'] = 0; // a slug that is unique by construction, not by luck

function routedLink(array $rules): array
{
    $user = User::factory()->create(['timezone' => 'UTC']);
    $page = BioPage::create(['user_id' => $user->id, 'slug' => 'route'.++$GLOBALS['routedLinkCount'], 'title' => 'R', 'is_published' => true]);
    $link = BioLink::create(['bio_page_id' => $page->id, 'type' => 'link', 'title' => 'Shop', 'url' => 'https://default.example/', 'order' => 0, 'is_active' => true, 'settings' => ['rules' => $rules]]);

    return [$user, $page, $link];
}

test('rules decide by device, system, hours and country, first match wins', function () {
    [, , $link] = routedLink([
        ['country' => 'id, sg', 'device' => 'any', 'os' => 'any', 'from' => '', 'to' => '', 'url' => 'https://local.example/'],
        ['country' => '', 'device' => 'mobile', 'os' => 'ios', 'from' => '', 'to' => '', 'url' => 'https://ios.example/'],
        ['country' => '', 'device' => 'any', 'os' => 'any', 'from' => '22', 'to' => '6', 'url' => 'https://night.example/'],
    ]);
    $day = now()->setTime(12, 0);
    $night = now()->setTime(23, 30);
    $early = now()->setTime(3, 0);
    $none = fn () => null;
    expect($link->routedUrl(['device' => 'Desktop', 'os' => 'Windows'], fn () => 'ID', $day))->toBe('https://local.example/')
        ->and($link->routedUrl(['device' => 'Mobile', 'os' => 'iOS'], fn () => 'US', $day))->toBe('https://ios.example/')
        ->and($link->routedUrl(['device' => 'Desktop', 'os' => 'Windows'], fn () => 'US', $night))->toBe('https://night.example/')
        ->and($link->routedUrl(['device' => 'Desktop', 'os' => 'Windows'], fn () => 'US', $early))->toBe('https://night.example/')
        ->and($link->routedUrl(['device' => 'Desktop', 'os' => 'Windows'], $none, $day))->toBeNull();
});

test('the country is only looked up when a rule asks for it', function () {
    [, , $link] = routedLink([['country' => '', 'device' => 'mobile', 'os' => 'any', 'from' => '', 'to' => '', 'url' => 'https://m.example/']]);
    $called = false;
    $link->routedUrl(['device' => 'Mobile', 'os' => 'Android'], function () use (&$called) {
        $called = true;

        return 'ID';
    }, now());
    expect($called)->toBeFalse();
});

test('the click route follows a matching rule and falls back to the link address', function () {
    [$user, $page, $link] = routedLink([['country' => '', 'device' => 'any', 'os' => 'android', 'from' => '', 'to' => '', 'url' => 'https://play.example/x']]);
    $android = 'Mozilla/5.0 (Linux; Android 14; Pixel 8) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0 Mobile Safari/537.36';
    $this->withHeader('User-Agent', $android)->get(route('bio.public.click', $link->public_id))->assertRedirect('https://play.example/x');
    $mac = 'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.0 Safari/605.1.15';
    $this->withHeader('User-Agent', $mac)->get(route('bio.public.click', $link->public_id))->assertRedirect('https://default.example/');
});

test('rules are validated and checked for safety when saved', function () {
    [$user, $page, $link] = routedLink([]);
    $this->actingAs($user);
    $ok = ['settings' => ['rules' => [['country' => 'ID,SG', 'device' => 'mobile', 'os' => 'ios', 'from' => 9, 'to' => 17, 'url' => 'https://ok.example/']]]];
    $this->putJson("/bio/{$page->slug}/links/{$link->id}", $ok)->assertOk();
    expect($link->fresh()->routingRules())->toHaveCount(1);
    foreach ([
        ['url' => 'javascript:alert(1)'],
        ['url' => 'https://ok.example/', 'country' => 'Indonesia'],
        ['url' => 'https://ok.example/', 'device' => 'fridge'],
        ['url' => 'https://ok.example/', 'from' => 30, 'to' => 2],
    ] as $rule) {
        $this->putJson("/bio/{$page->slug}/links/{$link->id}", ['settings' => ['rules' => [$rule]]])->assertStatus(422);
    }
    $this->putJson("/bio/{$page->slug}/links/{$link->id}", ['settings' => ['rules' => array_fill(0, 11, ['url' => 'https://ok.example/'])]])->assertStatus(422);
});

/** The address a visitor at $utc is sent to. */
function hoursTarget(BioLink $link, string $utc): string
{
    test()->travelTo(CarbonImmutable::parse($utc, 'UTC'));

    return (string) test()->get(route('bio.public.click', $link->public_id))->headers->get('Location');
}

test('hours are read in the zone stored with the link, also when the clocks change', function () {
    [, , $link] = routedLink([['from' => 9, 'to' => 17, 'url' => 'https://open.example/']]);
    $zone = fn (string $name) => $link->forceFill(['settings' => ['rules_timezone' => $name] + $link->settings])->save();

    $zone('Asia/Jakarta');
    expect(hoursTarget($link, '2026-06-01 02:30'))->toBe('https://open.example/') // 09:30 in Jakarta
        ->and(hoursTarget($link, '2026-06-01 11:00'))->toBe('https://default.example/'); // 18:00
    $zone('Europe/Berlin'); // the clocks go forward on 28 March 2027
    expect(hoursTarget($link, '2027-03-27 07:30'))->toBe('https://default.example/') // 08:30
        ->and(hoursTarget($link, '2027-03-29 07:30'))->toBe('https://open.example/'); // 09:30
});

test('rules from before the zone was stored keep their hours, and the editor says which zone that is', function () {
    [$user, $page, $link] = routedLink([['from' => 9, 'to' => 17, 'url' => 'https://open.example/']]);
    $user->forceFill(['timezone' => null])->save();
    expect(hoursTarget($link, '2026-06-01 09:30'))->toBe('https://open.example/')
        ->and(hoursTarget($link, '2026-06-01 02:30'))->toBe('https://default.example/');
    $this->actingAs($user)->get("/bio/{$page->slug}/edit")->assertOk()->assertSee('"rulesZone":"UTC"', false)->assertSee('Time zone of the hours')->assertDontSee('hours of the day (your time zone)');

    // saved by an editor tab from before: nothing shifts either
    $this->putJson("/bio/{$page->slug}/links/{$link->id}", ['settings' => ['rules' => [['from' => 9, 'to' => 17, 'url' => 'https://open.example/']]]])->assertOk();
    expect($link->fresh()->rulesTimezone($user->fresh()))->toBe('UTC');
    foreach (['Asia/Jakarta' => 200, 'Asia/Calcutta' => 200, 'Mars/Base' => 422] as $zone => $status) {
        $this->putJson("/bio/{$page->slug}/links/{$link->id}", ['settings' => ['rules_timezone' => $zone, 'rules' => []]])->assertStatus($status);
    }
    expect($link->fresh()->rulesTimezone())->toBe('Asia/Calcutta');
});
