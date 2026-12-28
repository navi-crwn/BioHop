<?php

use App\Models\User;
use App\Support\BioLimits;
use Hop\Bio\Models\BioPage;

/*
| The shortest page address comes from the settings (BioLimits). Every screen where an address is typed says so while
| typing (bio::partials.slug-rule), and the server keeps the same rule for a new page, a rename and a copy.
*/

test('every screen with an address field carries the minimum from the settings', function () {
    BioLimits::save(['bio.slug_min_length' => 7]);
    $user = User::factory()->create();
    BioPage::create(['user_id' => $user->id, 'slug' => 'addresspage', 'title' => 'Address']);
    $this->actingAs($user);
    foreach (['/bio/create', '/bio/create?classic=1', '/bio/import', '/bio/addresspage/edit'] as $path) {
        $html = $this->get($path)->assertOk()->getContent();
        expect($html)->toContain('window.bioSlug')->toMatch('/window\.bioSlug = \{\s+min: 7,/')->toContain('Use at least 7 letters or numbers.');
    }
    expect($this->get('/bio/addresspage/edit')->getContent())->toContain('id="bfsettin-slug"');
});

test('the address check says at once that an address is too short', function () {
    $this->actingAs(User::factory()->create());
    $this->getJson('/bio/check-slug?slug=kopi')->assertOk()->assertJson(['available' => false, 'message' => 'Use at least 5 letters or numbers.']);
    $this->getJson('/bio/check-slug?slug=kopis')->assertOk()->assertJson(['available' => true]);
});

test('a page can be renamed within the rules, and the old address is gone', function () {
    $user = User::factory()->create();
    $page = BioPage::create(['user_id' => $user->id, 'slug' => 'oldname', 'title' => 'Name', 'is_published' => true]);
    BioPage::create(['user_id' => User::factory()->create()->id, 'slug' => 'takenname', 'title' => 'Other']);
    $this->actingAs($user);
    foreach (['kopi', 'takenname', 'two--hyphens'] as $refused) {
        $this->putJson('/bio/oldname', ['slug' => $refused])->assertStatus(422)->assertJsonValidationErrors('slug');
    }
    $this->putJson('/bio/oldname', ['slug' => 'New-Name'])->assertOk()->assertJsonPath('bioPage.slug', 'new-name');
    expect($page->fresh()->slug)->toBe('new-name');
    $this->get('/b/new-name')->assertOk();
    $this->get('/b/oldname')->assertNotFound();
});

test('a page with an address shorter than today’s minimum keeps saving', function () {
    $user = User::factory()->create();
    BioPage::create(['user_id' => $user->id, 'slug' => 'abc', 'title' => 'Short']);
    $this->actingAs($user)->putJson('/bio/abc', ['slug' => 'abc', 'title' => 'Still short'])->assertOk();
    $this->getJson('/bio/check-slug?slug=abc&current=abc')->assertJson(['available' => true]);
});

test('a copy gets an address that meets the minimum too', function () {
    BioLimits::save(['bio.slug_min_length' => 12, 'bio.max_pages_per_user' => 10]);
    $user = User::factory()->create();
    BioPage::create(['user_id' => $user->id, 'slug' => 'abc', 'title' => 'Short']);
    BioPage::create(['user_id' => $user->id, 'slug' => 'a-long-page-address1', 'title' => 'Long']);
    $this->actingAs($user);
    foreach (['abc', 'abc', 'a-long-page-address1', 'a-long-page-address1'] as $slug) {
        $this->post("/bio/{$slug}/duplicate")->assertRedirect()->assertSessionHasNoErrors();
    }
    $made = BioPage::where('title', 'like', '%(Copy)')->orderBy('id')->pluck('slug')->all();
    expect($made)->toBe(['abccopy00001', 'abccopy00002', 'a-long-page-addrcopy', 'a-long-page-addcopy2']);
    foreach ($made as $slug) {
        $this->getJson("/bio/check-slug?slug={$slug}&current={$slug}")->assertJson(['available' => true]);
    }
});
