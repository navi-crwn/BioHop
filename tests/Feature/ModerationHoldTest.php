<?php

use App\Models\AbuseFlag;
use App\Models\HopApp;
use App\Models\User;
use App\Support\HopSignature;
use App\Support\Moderation;
use Hop\Bio\Models\BioLink;
use Hop\Bio\Models\BioPage;
use Illuminate\Support\Facades\DB;

const HOLD_SECRET = 'moderation-test-secret-000000000000000000';

/** One signed call the way Imperium makes it. */
function imperium($test, string $path, string $action)
{
    HopApp::where('slug', 'imperium')->exists() || HopApp::factory()->imperium(HOLD_SECRET)->create();
    $body = json_encode(['action' => $action, 'reason' => 'internal note']);
    $path = '/api/hop/'.$path.'/actions';
    [$ts, $nonce] = [(string) time(), HopSignature::b64(random_bytes(16))];

    return $test->call('POST', $path, [], [], [], [
        'CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json', 'HTTP_X_HOP_APP' => 'imperium', 'HTTP_X_HOP_TIMESTAMP' => $ts,
        'HTTP_X_HOP_NONCE' => $nonce, 'HTTP_X_HOP_ACTOR' => '7',
        'HTTP_X_HOP_SIGNATURE' => HopSignature::b64(hash_hmac('sha256', HopSignature::stringToSign('imperium', $ts, $nonce, 'POST', $path, $body), HOLD_SECRET, true)),
    ], $body);
}

/** @return array{User, BioPage, BioLink} */
function heldBlock($test, string $slug = 'heldpage'): array
{
    $user = User::factory()->create();
    $page = indexablePage($user, $slug);
    $block = $page->links()->first();
    $block->update(['url' => 'https://bad.example/offer']);
    imperium($test, 'content/block/'.$block->id, 'disable')->assertOk();

    return [$user, $page, $block->fresh()];
}

test('a block an admin switched off stays off in the editor, and the owner reads why', function () {
    [$user, , $block] = heldBlock($this);
    expect($block->is_active)->toBeFalse();
    $this->actingAs($user);

    $this->putJson("/bio/heldpage/links/{$block->id}", ['is_active' => true])->assertStatus(422)->assertJsonPath('errors.is_active.0', fn ($m) => str_contains($m, 'A moderator switched this off') && ! str_contains($m, 'internal note'));
    $this->putJson("/bio/heldpage/links/{$block->id}", ['is_active' => null])->assertStatus(422);
    $this->postJson("/bio/heldpage/links/{$block->id}/toggle")->assertStatus(422)->assertJsonPath('message', fn ($m) => str_contains($m, 'A moderator switched this off'));
    expect($block->fresh()->is_active)->toBeFalse();
    // everything else on the block can still be changed
    $this->putJson("/bio/heldpage/links/{$block->id}", ['title' => 'New title', 'is_active' => false])->assertOk();
    $this->get('/bio/heldpage/edit')->assertOk()->assertSee('A moderator switched this off');
});

test('a version from before does not switch a held block on, also when the block was deleted in between', function () {
    [$user, $page, $block] = heldBlock($this);
    $page->revisions()->delete();
    $block->newQuery()->whereKey($block->id)->update(['is_active' => true]);
    $this->actingAs($user)->postJson('/bio/heldpage/revisions', ['label' => 'Before'])->assertSuccessful();
    $block->newQuery()->whereKey($block->id)->update(['is_active' => false]);
    $version = $page->revisions()->first();

    $this->postJson("/bio/heldpage/revisions/{$version->id}/restore")->assertOk();
    expect($block->fresh()->is_active)->toBeFalse();

    $this->deleteJson("/bio/heldpage/links/{$block->id}")->assertOk();
    $this->postJson("/bio/heldpage/revisions/{$version->id}/restore")->assertOk();
    $again = $page->links()->where('url', 'https://bad.example/offer')->first();
    expect($again->id)->not->toBe($block->id)->and($again->is_active)->toBeFalse()->and(AbuseFlag::locks('bio_link', $again->id))->toBeTrue();
    $this->postJson("/bio/heldpage/links/{$again->id}/toggle")->assertStatus(422);
});

test('a held text block brought back from a version stays off too', function () {
    $user = User::factory()->create();
    $page = indexablePage($user, 'textheld');
    $text = BioLink::create(['bio_page_id' => $page->id, 'type' => 'text', 'title' => 'T', 'content' => 'Bad words', 'order' => 9, 'is_active' => true]);
    $this->actingAs($user)->postJson('/bio/textheld/revisions', ['label' => 'Before'])->assertSuccessful();
    imperium($this, 'content/block/'.$text->id, 'disable')->assertOk();
    $this->actingAs($user)->deleteJson("/bio/textheld/links/{$text->id}")->assertOk();
    $this->postJson('/bio/textheld/revisions/'.$page->revisions()->where('label', 'Before')->value('id').'/restore')->assertOk();
    $again = $page->links()->where('type', 'text')->first();
    expect($again->is_active)->toBeFalse()->and(AbuseFlag::locks('bio_link', $again->id))->toBeTrue();
});

test('a block an admin deleted does not come back from a version', function () {
    $user = User::factory()->create();
    $page = indexablePage($user, 'gonepage');
    $block = $page->links()->first();
    $this->actingAs($user)->postJson('/bio/gonepage/revisions', ['label' => 'Before'])->assertSuccessful();
    imperium($this, 'content/block/'.$block->id, 'delete')->assertOk();
    $version = $page->revisions()->where('label', 'Before')->first();
    expect($version->blocks_count)->toBe(2)->and($version->snapshot)->not->toContain('example.com\/0');
    $this->actingAs($user)->postJson("/bio/gonepage/revisions/{$version->id}/restore")->assertOk();
    expect($page->links()->where('url', 'https://example.com/0')->exists())->toBeFalse()->and($page->links()->count())->toBe(2);
});

test('the address of a held block cannot be used again in a new block, an edited block, the wizard or an import', function () {
    [$user, $page, $block] = heldBlock($this);
    $this->actingAs($user);
    $this->postJson('/bio/heldpage/links', ['type' => 'link', 'title' => 'Again', 'url' => 'HTTPS://BAD.example/offer/'])->assertStatus(422)->assertJsonPath('errors.url.0', fn ($m) => str_contains($m, 'A moderator switched off a block with this address'));
    $other = $page->links()->where('id', '!=', $block->id)->first();
    $this->putJson("/bio/heldpage/links/{$other->id}", ['settings' => ['rules' => [['url' => 'https://bad.example/offer']]]])->assertStatus(422);
    $this->postJson('/bio/wizard', ['slug' => 'wizardnew', 'title' => 'W', 'links' => ['bad.example/offer']])->assertStatus(422);
    // still so after the owner changed or deleted the held block
    $this->putJson("/bio/heldpage/links/{$block->id}", ['url' => 'https://example.com/fine', 'is_active' => false])->assertOk();
    $this->deleteJson("/bio/heldpage/links/{$block->id}")->assertOk();
    $this->postJson('/bio/heldpage/links', ['type' => 'link', 'title' => 'Again', 'url' => 'https://bad.example/offer'])->assertStatus(422);
    // any other path that creates blocks ends with the block switched off
    expect(BioLink::create(['bio_page_id' => $page->id, 'type' => 'link', 'title' => 'x', 'url' => 'https://bad.example/offer', 'order' => 5, 'is_active' => true])->is_active)->toBeFalse();
    // another account, and another address, are free
    $this->postJson('/bio/heldpage/links', ['type' => 'link', 'title' => 'Fine', 'url' => 'https://bad.example/other'])->assertOk();
    $neighbour = indexablePage(User::factory()->create(), 'neighbour');
    $this->actingAs($neighbour->user)->postJson('/bio/neighbour/links', ['type' => 'link', 'title' => 'Mine', 'url' => 'https://bad.example/offer'])->assertOk();
});

test('the text of a held text block cannot be pasted into a new block', function () {
    $user = User::factory()->create();
    $page = indexablePage($user, 'textpage');
    $text = BioLink::create(['bio_page_id' => $page->id, 'type' => 'text', 'title' => 'T', 'content' => 'Bad  words here', 'order' => 9, 'is_active' => true]);
    imperium($this, 'content/block/'.$text->id, 'disable')->assertOk();
    $this->actingAs($user)->postJson('/bio/textpage/links', ['type' => 'text', 'title' => 'Other', 'content' => '<b>bad words</b> here'])->assertStatus(422);
    $this->postJson('/bio/textpage/links', ['type' => 'text', 'title' => 'Other', 'content' => 'Good words'])->assertOk();
    $this->postJson('/bio/textpage/links', ['type' => 'divider'])->assertOk();
});

test('a copy of the page keeps the held block off and the mark on', function () {
    [$user, $page] = heldBlock($this);
    $text = BioLink::create(['bio_page_id' => $page->id, 'type' => 'text', 'title' => 'T', 'content' => 'Bad words', 'order' => 9, 'is_active' => true]);
    imperium($this, 'content/block/'.$text->id, 'disable')->assertOk();
    imperium($this, 'content/page/'.$page->id, 'mark_nsfw')->assertOk();
    $this->actingAs($user)->post('/bio/heldpage/duplicate')->assertRedirect();
    $copy = BioPage::where('slug', 'heldpagecopy')->first();
    foreach ($copy->links()->where('is_active', false)->get() as $block) {
        $this->postJson("/bio/heldpagecopy/links/{$block->id}/toggle")->assertStatus(422);
    }
    expect($copy->links()->where('is_active', false)->count())->toBe(2)->and($copy->isAdult())->toBeTrue();
    $this->putJson('/bio/heldpagecopy', ['content_warning' => 'none'])->assertStatus(422);
});

test('a page marked by an admin keeps its warning; the owner may raise it', function () {
    $user = User::factory()->create();
    $page = indexablePage($user, 'markpage');
    imperium($this, 'content/page/'.$page->id, 'mark_sensitive')->assertOk();
    $this->actingAs($user);
    $this->putJson('/bio/markpage', ['content_warning' => 'none'])->assertStatus(422)->assertJsonPath('errors.content_warning.0', fn ($m) => str_contains($m, 'A moderator marked this page as sensitive'));
    $this->putJson('/bio/markpage', ['is_adult_content' => false])->assertStatus(422);
    $this->putJson('/bio/markpage', ['title' => 'Still editable', 'content_warning' => 'sensitive'])->assertOk();
    $this->putJson('/bio/markpage', ['content_warning' => 'adult'])->assertOk();
    $this->putJson('/bio/markpage', ['content_warning' => 'sensitive'])->assertOk();
    // a save that goes around the controller ends at the mark as well
    $page->fresh()->update(['content_warning' => 'none', 'is_adult_content' => false]);
    expect($page->fresh()->content_warning)->toBe('sensitive');
    $this->get('/bio/markpage/edit')->assertOk()->assertSee('A moderator marked this page as sensitive content');

    imperium($this, 'content/page/'.$page->id, 'mark_nsfw')->assertOk();
    $this->putJson('/bio/markpage', ['content_warning' => 'sensitive'])->assertStatus(422);
    imperium($this, 'content/page/'.$page->id, 'unmark_nsfw')->assertOk()->assertJsonPath('data.flags', []);
    $this->putJson('/bio/markpage', ['content_warning' => 'adult'])->assertOk();
    $this->putJson('/bio/markpage', ['content_warning' => 'none'])->assertOk();
    expect($page->fresh()->content_warning)->toBe('none');
});

test('restoring the finding of a mark gives the page back the warning its owner had chosen', function () {
    $page = indexablePage(User::factory()->create(), 'markback', ['content_warning' => 'sensitive']);
    imperium($this, 'content/page/'.$page->id, 'mark_nsfw')->assertOk();
    $flag = AbuseFlag::where('action', 'marked')->first();
    $page->newQuery()->whereKey($page->id)->update(['is_published' => false]);
    imperium($this, 'reports/'.$flag->id, 'restore')->assertOk();
    expect($page->fresh()->content_warning)->toBe('sensitive')->and($page->fresh()->is_published)->toBeFalse();
});

test('no purge takes a block an admin switched off, or a marked page', function () {
    config(['safety.purge_after_days' => 30]);
    [, $page, $block] = heldBlock($this);
    imperium($this, 'content/page/'.$page->id, 'mark_nsfw')->assertOk();
    $page->fresh()->update(['is_published' => false]);
    $this->travel(200)->days();
    $this->artisan('abuse:scan --full --purge')->assertSuccessful();
    expect($block->fresh())->not->toBeNull()->and($page->fresh())->not->toBeNull();
    // LinkHop's own purge reads the shared table for this action only
    expect(AbuseFlag::where('action', 'disabled')->count())->toBe(0);
});

test('an admin who lifts the hold gives the block back, but a block its owner had off stays off', function () {
    [$user, $page, $block] = heldBlock($this);
    imperium($this, 'content/block/'.$block->id, 'enable')->assertOk()->assertJsonPath('data.status', 'active');
    $this->actingAs($user)->postJson("/bio/heldpage/links/{$block->id}/toggle")->assertOk();
    $this->postJson("/bio/heldpage/links/{$block->id}/toggle")->assertOk()->assertJsonPath('is_active', true);

    $own = $page->links()->where('id', '!=', $block->id)->first();
    $own->update(['is_active' => false]);
    imperium($this, 'content/block/'.$own->id, 'disable')->assertOk();
    $this->actingAs($user)->postJson("/bio/heldpage/links/{$own->id}/toggle")->assertStatus(422);
    imperium($this, 'content/block/'.$own->id, 'enable')->assertOk()->assertJsonPath('data.status', 'disabled');
    $this->actingAs($user)->postJson("/bio/heldpage/links/{$own->id}/toggle")->assertOk()->assertJsonPath('is_active', true);
});

test('a draft an admin unpublished is not published by lifting that, a page that was live is', function () {
    $user = User::factory()->create();
    $draft = indexablePage($user, 'draftpage', ['is_published' => false]);
    imperium($this, 'content/page/'.$draft->id, 'unpublish')->assertOk();
    $this->actingAs($user)->putJson('/bio/draftpage', ['is_published' => true])->assertStatus(422);
    imperium($this, 'content/page/'.$draft->id, 'publish')->assertOk()->assertJsonPath('data.status', 'draft');
    $this->actingAs($user)->putJson('/bio/draftpage', ['is_published' => true])->assertOk();
    imperium($this, 'content/page/'.$draft->id, 'unpublish')->assertOk();
    imperium($this, 'content/page/'.$draft->id, 'publish')->assertOk()->assertJsonPath('data.status', 'published');
});

test('what the owner switched off, the owner switches on', function () {
    $user = User::factory()->create();
    $page = indexablePage($user, 'ownoff');
    $block = $page->links()->first();
    $this->actingAs($user)->postJson("/bio/ownoff/links/{$block->id}/toggle")->assertOk()->assertJsonPath('is_active', false);
    $this->postJson("/bio/ownoff/links/{$block->id}/toggle")->assertOk()->assertJsonPath('is_active', true);
    $this->putJson('/bio/ownoff', ['is_published' => false])->assertOk();
    $this->putJson('/bio/ownoff', ['is_published' => true])->assertOk();
    $this->putJson('/bio/ownoff', ['content_warning' => 'adult'])->assertOk();
    $this->putJson('/bio/ownoff', ['content_warning' => 'none'])->assertOk();
    expect($page->fresh()->is_published)->toBeTrue()->and(AbuseFlag::count())->toBe(0);
});

test('a page a moderator took down sends nobody to its other address', function () {
    $page = indexablePage(User::factory()->create(), 'fallpage', ['fallback_url' => 'https://bad.example/']);
    $page->update(['is_published' => false]);
    $this->get('/b/fallpage')->assertRedirect('https://bad.example/');
    imperium($this, 'content/page/'.$page->id, 'unpublish')->assertOk();
    $this->get('/b/fallpage')->assertNotFound();
});

test('the owner reads the reason of the safety check, by kind', function (array $signals, string $text) {
    $flag = new AbuseFlag(['signals' => $signals]);
    expect(Moderation::reason($flag))->toContain($text)->toContain('Contact support');
})->with([
    [[], 'A moderator switched this off'], [['blacklisted', 'phishing'], 'block list'], [['phishing_shape'], 'passwords or codes'], [['malware'], 'can harm visitors'],
    [['gambling'], 'gambling or a scam'], [['csam'], 'our safety check'],
]);

test('blocks an admin switched off before this version are held from the activity log', function () {
    $user = User::factory()->create();
    $page = indexablePage($user, 'oldpage', ['content_warning' => 'adult', 'is_adult_content' => true], 4);
    [$a, $b, $c, $d] = $page->links()->get()->all();
    $log = fn (string $action, string $type, int $id) => DB::table('hop_audit')->insert(['actor' => '7', 'app_slug' => 'imperium', 'action' => $action, 'target_type' => $type, 'target_id' => (string) $id, 'created_at' => now()]);
    $log('disable', 'block', $a->id);                                  // still off
    $log('disable', 'block', $b->id);                                  // the owner switched it on again
    $log('disable', 'block', $c->id);
    $log('enable', 'block', $c->id); // lifted, then switched off by the owner
    $log('mark_nsfw', 'page', $page->id);
    BioLink::whereIn('id', [$a->id, $c->id, $d->id])->update(['is_active' => false]);

    foreach ([1, 2] as $run) {
        (require database_path('migrations/2026_12_29_000002_hold_blocks_admins_disabled_before.php'))->up();
        expect(AbuseFlag::where('action', 'held')->pluck('subject_id')->all())->toBe([$a->id])
            ->and(AbuseFlag::where('action', 'marked')->pluck('subject_id')->all())->toBe([$page->id]);
    }
    $this->actingAs($user)->postJson("/bio/oldpage/links/{$a->id}/toggle")->assertStatus(422);
    $this->postJson("/bio/oldpage/links/{$d->id}/toggle")->assertOk();
});
