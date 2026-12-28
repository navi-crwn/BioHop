<?php

use App\Http\Controllers\Api\HopBioController;
use App\Models\AbuseFlag;
use App\Models\AbuseReport;
use App\Models\User;
use App\Support\BioIndexability;
use Hop\Bio\Models\BioPage;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;

/* Things that started well and broke off on the way: a message, a click, a password, a report, a clean-up. */

beforeEach(function () {
    $this->user = User::factory()->create();
    $this->page = BioPage::create(['user_id' => $this->user->id, 'slug' => 'chainpage', 'title' => 'Chain', 'is_published' => true]);
});

test('the thank-you and the errors of a sign-up form show on the host the visitor came by', function () {
    URL::forceRootUrl('http://bio.test');
    $form = $this->page->links()->create(['type' => 'form', 'title' => 'Join', 'order' => 0, 'is_active' => true, 'settings' => ['fields' => ['name' => true, 'email' => true]]]);

    $bad = $this->post("http://hel.test/b/form/{$form->public_id}", ['name' => 'Ana', 'email' => 'no'])->assertStatus(303);
    expect($bad->headers->get('Location'))->toBe('/b/chainpage#form-'.$form->public_id);
    $this->get('http://hel.test/b/chainpage')->assertOk()->assertSee('value="Ana"', false);

    $sent = $this->post("http://hel.test/b/form/{$form->public_id}", ['name' => 'Ana', 'email' => 'ana@example.com', 'consent' => '1'])->assertStatus(303);
    expect($sent->headers->get('Location'))->toBe('/b/chainpage#form-'.$form->public_id)
        ->and(session('form_sent'))->toBe($form->public_id);
});

test('a click on a page behind a password or a warning goes out at once, on the same host', function (array $gate, array $answer) {
    URL::forceRootUrl('http://bio.test');
    $this->page->forceFill($gate)->save();
    $link = $this->page->links()->create(['type' => 'link', 'title' => 'Go', 'url' => 'https://example.com/go', 'order' => 0, 'is_active' => true]);
    $this->post('http://hel.test/b/chainpage', $answer)->assertStatus(303);
    $html = $this->get('http://hel.test/b/chainpage')->assertOk()->getContent();
    expect($html)->toContain('href="/b/click/'.$link->public_id.'"')->not->toContain('http://bio.test/b/click');
    $this->get('http://hel.test/b/click/'.$link->public_id)->assertRedirect('https://example.com/go');

    $this->flushSession();
    expect($this->get('http://hel.test/b/click/'.$link->public_id)->assertStatus(302)->headers->get('Location'))->toBe('/b/chainpage');
})->with([
    'password' => [['password_enabled' => true, 'password' => 'secret'], ['password' => 'secret']],
    '18+' => [['content_warning' => 'adult', 'is_adult_content' => true], ['age_confirm' => 'yes']],
]);

test('password protection cannot be switched on without a password', function () {
    $this->actingAs($this->user)->putJson('/bio/chainpage', ['password_enabled' => true])->assertJsonValidationErrors('password');
    expect($this->page->fresh()->password_enabled)->toBeFalse();
    $this->putJson('/bio/chainpage', ['password_enabled' => true, 'password' => 'secret'])->assertOk();
    $this->putJson('/bio/chainpage', ['password_enabled' => false])->assertOk();
    $this->putJson('/bio/chainpage', ['password_enabled' => true, 'password' => ''])->assertOk(); // the old password is still there
    $this->get('/bio/chainpage/edit')->assertOk()->assertSee('data-password-missing', false);
});

test('Save QR in the share dialog uses only names that exist', function () {
    expect($this->get('/b/chainpage')->assertOk()->getContent())->not->toContain('qrCornerStyle');
});

test('a page with a password is not in the sitemap', function () {
    $this->page->forceFill(['allow_indexing' => true, 'bio' => str_repeat('A long enough text. ', 5)])->save();
    foreach (range(1, 3) as $i) {
        $this->page->links()->create(['type' => 'link', 'title' => "L{$i}", 'url' => "https://example.com/{$i}", 'order' => $i, 'is_active' => true]);
    }
    expect(BioIndexability::passes($this->page->fresh()))->toBeTrue()->and(BioIndexability::scopeAllowed(BioPage::query())->count())->toBe(1);
    $this->page->forceFill(['password_enabled' => true, 'password' => 'secret'])->save();
    expect(BioIndexability::passes($this->page->fresh()))->toBeFalse()->and(BioIndexability::scopeAllowed(BioPage::query())->count())->toBe(0);
});

test('a new block keeps its animations', function () {
    $this->actingAs($this->user)->postJson('/bio/chainpage/links', ['type' => 'link', 'title' => 'A', 'url' => 'https://example.com', 'entrance_animation' => 'fade', 'attention_animation' => 'pulse'])->assertSuccessful();
    expect($this->page->links()->sole()->only(['entrance_animation', 'attention_animation']))->toBe(['entrance_animation' => 'fade', 'attention_animation' => 'pulse']);
});

test('reports follow a page to its new address and never point at a page made later', function () {
    $report = fn (array $data) => AbuseReport::create($data + ['email' => 'v@example.com', 'reason' => 'This page is not what it says.', 'ip_address' => '203.0.113.9', 'status' => 'open', 'source' => 'biohop']);
    $bySlug = $report(['slug' => 'ChainPage']);
    $byUrl = $report(['url' => 'https://hel.ink/b/chainpage?x=1']);
    $other = $report(['url' => 'https://hel.ink/b/chainpage-two']);
    $foreign = $report(['slug' => 'chainpage', 'source' => 'linkhop']);
    $this->actingAs($this->user)->putJson('/bio/chainpage', ['slug' => 'newchain'])->assertOk();
    expect($bySlug->fresh()->slug)->toBe('newchain')->and($byUrl->fresh()->slug)->toBe('newchain')
        ->and($other->fresh()->slug)->toBeNull()->and($foreign->fresh()->slug)->toBe('chainpage');

    $page = fn (AbuseReport $r) => (fn () => $this->reportedPage($r))->call(app(HopBioController::class));
    expect($page($bySlug->fresh())->id)->toBe($this->page->id);
    $this->page->forceFill(['created_at' => now()->addDay()])->save();
    expect($page($bySlug->fresh()))->toBeNull();
});

test('the clean-up after 30 days takes the pictures along', function () {
    Storage::fake('public');
    Storage::disk('public')->put('avatars/gone.webp', 'x');
    $this->page->forceFill(['avatar_url' => 'avatars/gone.webp', 'is_published' => false])->save();
    $flag = AbuseFlag::create(['subject_type' => 'bio_page', 'subject_id' => $this->page->id, 'user_id' => $this->user->id, 'score' => 100, 'signals' => ['x'], 'action' => AbuseFlag::ACTION_DISABLED, 'status' => AbuseFlag::STATUS_OPEN, 'summary' => 's']);
    DB::table('abuse_flags')->where('id', $flag->id)->update(['created_at' => now()->subDays(40)]);
    $this->artisan('abuse:scan', ['--full' => true, '--purge' => true])->assertSuccessful();
    expect($this->page->fresh())->toBeNull();
    Storage::disk('public')->assertMissing('avatars/gone.webp');
});

test('the words for blocks are in every language', function () {
    $view = file_get_contents(base_path('packages/bio/resources/views/editor/index.blade.php'));
    preg_match("/'blockNames' => .*/", $view, $line);
    preg_match_all("/__\\('([^']+)'\\)/", $line[0], $keys);
    expect(count($keys[1]))->toBeGreaterThan(38);
    foreach (glob(lang_path('*.json')) as $file) {
        $words = json_decode(file_get_contents($file), true);
        foreach ($keys[1] as $key) {
            expect(array_key_exists($key, $words))->toBeTrue(basename($file).': '.$key);
        }
    }
    // and every kind the editor names has its words in that line
    preg_match('/blockTypeName\\(type, brand\\) \\{.*?\\n        \\},/s', file_get_contents(resource_path('js/editor.js')), $js);
    preg_match_all("/: '([^']+)'/", $js[0], $names);
    expect(array_diff($names[1], $keys[1]))->toBe([]);
});
