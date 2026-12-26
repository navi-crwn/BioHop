<?php

use App\Models\User;
use Hop\Bio\Models\BioPage;

/*
| The wizard's last step picks colours or a named theme and the picture shape, so the first page looks right without
| the editor; optional steps (goal, platforms, links) can be skipped; a refresh keeps the answers.
*/

test('the wizard can create a page with a theme and a picture shape', function () {
    $this->actingAs(User::factory()->create())
        ->postJson('/bio/wizard', ['slug' => 'kopi-senja', 'title' => 'Kopi Senja', 'theme' => 'forest', 'palette' => 2, 'avatar_shape' => 'rounded'])
        ->assertOk();

    $page = BioPage::where('slug', 'kopi-senja')->firstOrFail();
    expect($page->theme)->toBe('forest')->and($page->avatar_shape)->toBe('rounded');
});

test('without a theme the palette still sets the colours and the shape defaults to a circle', function () {
    $this->actingAs(User::factory()->create())->postJson('/bio/wizard', ['slug' => 'warung-rina', 'title' => 'Warung Rina', 'palette' => 0])->assertOk();

    $page = BioPage::where('slug', 'warung-rina')->firstOrFail();
    expect($page->theme)->toBe('none')->and($page->avatar_shape)->toBe('circle');
});

test('unknown themes and shapes are refused', function () {
    $this->actingAs(User::factory()->create());
    $this->postJson('/bio/wizard', ['slug' => 'toko-satu', 'title' => 'T', 'theme' => 'nope'])->assertUnprocessable()->assertJsonValidationErrors('theme');
    $this->postJson('/bio/wizard', ['slug' => 'toko-satu', 'title' => 'T', 'avatar_shape' => 'star'])->assertUnprocessable()->assertJsonValidationErrors('avatar_shape');
});

test('the last step offers themes and shapes, and optional steps have Skip', function () {
    $html = $this->actingAs(User::factory()->create())->get('/bio/create?lang=id')->assertOk()->getContent();

    expect($html)->toContain('data-wizard-themes')->toContain('data-wizard-shapes')->toContain('data-wizard-skip')
        ->toContain('Pilih tampilan')->toContain('Lewati')->toContain('"forest":{"name":"Forest"')
        ->toContain("sessionStorage.getItem('bio-wizard')");
});

test('the phone preview writes the name in the theme\'s text colour, not its button colour', function () {
    $html = $this->actingAs(User::factory()->create())->get('/bio/create')->assertOk()->getContent();
    preg_match('#<script type="application/json" id="bio-wizard-config">(.*?)</script>#s', $html, $m);
    $themes = json_decode($m[1], true)['themes'];

    // Ocean's buttons are 20% white: as text on its light gradient the name could hardly be read.
    expect($themes['ocean']['text'])->toBe('#ffffff')->and($themes['ocean']['link_bg'])->toContain('0.2');
    expect($html)->toContain("titleText() { return this.theme ? (this.themes[this.theme].text || this.button())")
        ->toContain('color: var(--t, var(--b));');
});
