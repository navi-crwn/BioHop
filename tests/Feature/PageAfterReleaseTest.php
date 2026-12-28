<?php

use App\Models\User;
use App\Support\BioLimits;
use Hop\Bio\Models\BioLink;
use Hop\Bio\Models\BioPage;
use Hop\Bio\Support\BioRevisions;

/* The Verified check, addresses on hold on the home page, goal units and the greeting. */

beforeEach(function () {
    BioLimits::save(['bio.max_pages_per_user' => 5]);
    $this->user = User::factory()->create();
    $this->page = BioPage::create(['user_id' => $this->user->id, 'slug' => 'checkpage', 'title' => 'C']);
});

test('a version neither brings the Verified check back nor takes it away', function () {
    $this->actingAs($this->user);
    $this->page->forceFill(['badge' => 'verified'])->save();
    $with = BioRevisions::snapshot($this->page);
    $this->page->forceFill(['badge' => null])->save();
    $without = BioRevisions::snapshot($this->page);

    $this->postJson("/bio/checkpage/revisions/{$with->id}/restore")->assertOk();
    expect($this->page->fresh()->badge)->toBeNull();

    $this->page->fresh()->forceFill(['badge' => 'verified'])->save();
    $this->postJson("/bio/checkpage/revisions/{$without->id}/restore")->assertOk();
    expect($this->page->fresh()->badge)->toBe('verified');
});

test('a copy does not get the Verified check, other badges are copied', function (string $badge, ?string $copied) {
    $this->page->forceFill(['badge' => $badge])->save();
    $this->actingAs($this->user)->post('/bio/checkpage/duplicate')->assertRedirect();
    expect(BioPage::where('slug', 'checkpagecopy')->sole()->badge)->toBe($copied);
})->with([['verified', null], ['star', 'star']]);

test('the home page says an address on hold is taken', function () {
    $this->actingAs($this->user)->delete('/bio/checkpage')->assertRedirect();
    $this->getJson('/check-slug-public?slug=checkpage')->assertJson(['available' => true]); // its owner may take it back
    auth()->logout();
    $this->getJson('/check-slug-public?slug=checkpage')->assertJson(['available' => false]);
});

test('the preview reads the same goal units as money as the public page', function () {
    $block = new BioLink(['type' => 'goal', 'settings' => ['unit' => 'pcs']]);
    expect($block->goalAmount(10))->toBe('10 pcs');
    $preview = $this->actingAs($this->user)->get('/bio/checkpage/preview?editor=1')->assertOk()->getContent();
    expect($preview)->not->toContain('/^[A-Za-z]{3}$/.test(unit)')->toContain('IDR')->toContain('.includes(unit.toUpperCase())');
});

test('the greeting on My pages follows the clock of the browser', function () {
    $this->actingAs($this->user)->get('/bio')->assertOk()->assertSee('new Date().getHours()', false);
});
