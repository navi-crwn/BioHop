<?php

use App\Http\Middleware\ThrottleByNetwork;
use App\Models\User;
use App\Services\UserAgentService;
use Hop\Bio\Models\BioClick;
use Hop\Bio\Models\BioLink;
use Hop\Bio\Models\BioPage;
use Illuminate\Support\Facades\Schema;

// MariaDB refuses what does not fit its column, where SQLite keeps it: whatever a member sends is saved or refused with a
// message, never answered with a server fault. The suite runs on both.

/** Values that tend to be accepted by a rule and refused by a column. */
function oddValues(): array
{
    $long = fn (int $n, string $of = 'é') => str_repeat($of, $n);

    return [
        null, '', 0, -1, 256, 4294967296, 99999999999, '9999-12-31', '0001-01-01', '2040-06-01 10:00', 'abc', 'none', 'default', '#fff', 'true', [], ['a' => ['b' => 'c']],
        ...array_map($long, [20, 21, 30, 31, 50, 51, 60, 100, 101, 160, 200, 201, 255, 256, 500, 501, 2000, 5000, 10000, 70000]),
        'https://example.com/'.$long(480, 'a'), 'https://example.com/'.$long(480), '😀'.$long(4999, '😀'), $long(20000, '😀'),
    ];
}

/** @return list<string> "field: value" for every answer that is a server fault */
function serverFaults(string $method, string $url, array $fields, array $always = [], ?Closure $after = null): array
{
    $faults = [];
    if ($always !== []) {
        // the request is a good one before a field of it turns odd
        expect(test()->json($method, $url, $always)->status())->toBeLessThan(400, $url);
        $after && $after();
    }
    foreach ($fields as $field) {
        foreach (oddValues() as $value) {
            $body = $always;
            data_set($body, $field, $value);
            $answer = test()->json($method, $url, $body);
            if ($answer->status() >= 500) {
                $faults[] = $field.': '.mb_substr(json_encode($value, JSON_UNESCAPED_UNICODE), 0, 24).' ('.mb_strlen(json_encode($value, JSON_UNESCAPED_UNICODE)).') '.mb_substr((string) $answer->json('message'), 0, 110);
            }
            $after && $after();
        }
    }

    return $faults;
}

beforeEach(function () {
    $this->withoutMiddleware(ThrottleByNetwork::class);
    $this->user = User::factory()->create();
    $this->page = BioPage::create(['user_id' => $this->user->id, 'slug' => 'oddpage', 'title' => 'Odd', 'is_published' => true]);
    $this->actingAs($this->user);
});

test('no field of a page can break its save', function () {
    $fields = array_diff(Schema::getColumnListing('bio_pages'), ['id', 'user_id', 'slug', 'created_at', 'updated_at', 'view_count', 'webhook_secret']);
    expect(serverFaults('PUT', '/bio/oddpage', $fields))->toBe([]);
});

test('an emptied look goes back to the default, an emptied switch is off', function () {
    $this->page->update(['text_color' => '#123456', 'button_shape' => 'pill', 'hide_branding' => true]);
    $this->putJson('/bio/oddpage', ['text_color' => '', 'button_shape' => null, 'hide_branding' => null])->assertOk();
    expect($this->page->fresh()->only(['text_color', 'button_shape', 'hide_branding']))->toBe(['text_color' => '#000000', 'button_shape' => 'rounded', 'hide_branding' => false]);
    // the list in the model is the list of the database
    foreach ([[BioPage::class, 'bio_pages', ['id', 'user_id', 'slug', 'title', 'view_count']], [BioLink::class, 'bio_links', ['id', 'bio_page_id', 'type', 'click_count']]] as [$model, $table, $own]) {
        $never = collect(Schema::getColumns($table))->where('nullable', false)->pluck('name')->diff($own)->sort()->values()->all();
        expect(collect($model::DEFAULTS)->keys()->diff($own)->sort()->values()->all())->toBe($never);
    }
});

test('no field of a block can break its save', function () {
    $fields = array_diff(Schema::getColumnListing('bio_links'), ['id', 'bio_page_id', 'public_id', 'created_at', 'updated_at', 'click_count']);
    $block = $this->page->links()->create(['type' => 'link', 'title' => 'x', 'url' => 'https://example.com', 'order' => 0, 'is_active' => true]);
    expect(serverFaults('PUT', "/bio/oddpage/links/{$block->id}", $fields))->toBe([])
        ->and(serverFaults('POST', '/bio/oddpage/links', $fields, ['type' => 'link', 'title' => 'x', 'url' => 'https://example.com'], fn () => $this->page->links()->where('id', '!=', $block->id)->delete()))->toBe([]);
});

test('the wizard, the classic form, a version name, a form block and a report cannot break either', function () {
    $clear = fn () => BioPage::where('slug', '!=', 'oddpage')->get()->each->delete();
    $form = $this->page->links()->create(['type' => 'form', 'title' => 'x', 'order' => 0, 'is_active' => true, 'settings' => ['fields' => ['name' => true, 'email' => true, 'phone' => true, 'message' => true]]]);
    config(['services.turnstile.secret' => null, 'services.turnstile.site_key' => null]);

    expect(serverFaults('POST', '/bio/wizard', ['title', 'bio', 'platforms', 'links', 'palette', 'template'], ['slug' => 'oddwiz', 'title' => 'x'], $clear))->toBe([])
        ->and(serverFaults('POST', '/bio', ['title', 'bio', 'qr_settings', 'content_warning', 'warning_reason'], ['slug' => 'oddform', 'title' => 'x'], $clear))->toBe([])
        ->and(serverFaults('POST', '/bio/oddpage/revisions', ['label']))->toBe([])
        ->and(serverFaults('POST', '/b/form/'.$form->public_id, ['name', 'email', 'phone', 'message', 'consent'], ['name' => 'A', 'email' => 'a@example.com', 'phone' => '081234567890', 'message' => 'x']))->toBe([])
        ->and(serverFaults('POST', '/report-abuse', ['slug', 'url', 'email', 'reason'], ['slug' => 'oddpage', 'url' => 'https://example.com', 'email' => 'a@example.com', 'reason' => 'It is a bad page.']))->toBe([]);
});

test('a click from any kind of device is counted', function () {
    $block = $this->page->links()->create(['type' => 'link', 'title' => 'x', 'url' => 'https://example.com', 'order' => 0, 'is_active' => true]);
    $this->mock(UserAgentService::class)->shouldReceive('parse')->andReturn(['device' => 'Portable media player', 'browser' => str_repeat('Browser', 10), 'os' => 'Unknown', 'bot' => false]);
    $this->get('/b/click/'.$block->public_id)->assertRedirect('https://example.com');
    expect(BioClick::count())->toBe(1);
});

test('a date the database cannot keep is refused in the language of the member', function () {
    $this->withUnencryptedCookie('hop_lang', 'id')->withCredentials();
    $this->postJson('/bio/oddpage/links', ['type' => 'countdown', 'title' => 'x', 'countdown_date' => '2050-01-01 10:00'])
        ->assertStatus(422)->assertJsonPath('errors.countdown_date.0', 'Pilih tanggal antara 1970 dan 2037.');
    $this->postJson('/bio/oddpage/links', ['type' => 'countdown', 'title' => 'x', 'countdown_date' => '2037-12-31 10:00'])->assertOk();
});
