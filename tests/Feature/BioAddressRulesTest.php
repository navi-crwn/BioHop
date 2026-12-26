<?php

use App\Models\User;
use Hop\Bio\Models\BioPage;

/*
| BH2-02: a page address follows the same characters as a LinkHop short link (letters, digits, single hyphens), and
| a refused address says why in plain words, never "The slug field format is invalid."
*/

test('an address with single hyphens is accepted', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->post('/bio', ['title' => 'Kopi', 'slug' => 'kopi-senja'])->assertSessionHasNoErrors();
    expect(BioPage::where('slug', 'kopi-senja')->exists())->toBeTrue();
});

test('spaces, other signs and loose hyphens are refused with a plain message', function (string $slug) {
    $this->actingAs(User::factory()->create())->postJson('/bio', ['title' => 'Kopi', 'slug' => $slug])
        ->assertUnprocessable()
        ->assertJsonPath('errors.slug.0', 'Use letters, numbers and hyphens only (like kopi-senja): no spaces, and no hyphen at the start or end.');
})->with(['kopi senja', 'kopi_senja', '-kopisenja', 'kopisenja-', 'kopi--senja', 'kopi.senja']);

test('a short address says how long it has to be', function () {
    $this->actingAs(User::factory()->create())->postJson('/bio', ['title' => 'Kopi', 'slug' => 'kopi'])
        ->assertUnprocessable()
        ->assertJsonPath('errors.slug.0', 'Use at least 5 letters or numbers.');
});

test('the wizard and the home page check use the same rule', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->getJson(route('bio.check-slug', ['slug' => 'kopi-senja']))->assertOk()->assertJson(['available' => true]);
    $this->actingAs($user)->getJson(route('bio.check-slug', ['slug' => 'kopi_senja']))->assertOk()->assertJson(['available' => false])
        ->assertJsonPath('message', 'Use letters, numbers and hyphens only (like kopi-senja): no spaces, and no hyphen at the start or end.');

    auth()->logout();
    $this->getJson('/check-slug-public?slug=kopi-senja')->assertOk()->assertJson(['available' => true]);
    $this->getJson('/check-slug-public?slug=kopi_senja')->assertOk()->assertJson(['available' => false]);
    $this->getJson('/check-slug-public?slug=kopi')->assertOk()->assertJson(['available' => false, 'message' => 'Use at least 5 letters or numbers.']);
});

test('the wizard says hyphens are fine and how long the address must be', function () {
    $html = $this->actingAs(User::factory()->create())->get('/bio/create')->assertOk()->getContent();

    expect($html)->toContain('Letters, numbers and hyphens, 5 or more (like kopi-senja).')
        ->toContain('pattern="[A-Za-z0-9]+(-[A-Za-z0-9]+)*"')
        ->not->toContain('Letters and numbers only.');
});
