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

function wizardConfig(string $html): array
{
    preg_match('#<script type="application/json" id="bio-wizard-config">(.*?)</script>#s', $html, $m);

    return json_decode($m[1], true);
}

test('the phone preview writes the name in the theme\'s text colour, not its button colour', function () {
    $html = $this->actingAs(User::factory()->create())->get('/bio/create')->assertOk()->getContent();
    $themes = wizardConfig($html)['themes'];

    // Ocean's buttons are translucent: as text on its gradient the name could hardly be read.
    expect($themes['ocean']['text'])->toBe('#ffffff')->and($themes['ocean']['link_bg'])->toStartWith('rgba(');
    expect($html)->toContain('titleText() { return this.look().text || this.button(); }')
        ->toContain('color: var(--t, var(--b));');
});

test('the goal picks the starting look, in the preview and on the finished page', function () {
    $this->actingAs(User::factory()->create());
    $html = $this->get('/bio/create')->assertOk()->getContent();
    $looks = wizardConfig($html)['looks'];

    // Choosing a goal lets go of the first colours; without that they were always sent and the goal did nothing.
    expect($html)->toContain('this.goal = id; this.palette = null; this.theme = null;')->toContain('@click="pickGoal(g.id)"');
    foreach (['creator' => 'galaxy', 'business' => 'minimal-light', 'personal' => 'sunset'] as $goal => $theme) {
        expect($looks[$goal]['background'])->toBe(config("bio-themes.presets.$theme.background"));
        $this->postJson('/bio/wizard', ['slug' => 'toko-'.$goal, 'title' => 'T', 'goal' => $goal])->assertOk();
        expect(BioPage::where('slug', 'toko-'.$goal)->sole()->theme)->toBe($theme);
    }
    expect($looks['none']['link_bg'])->toBe(config('bio-themes.defaults.link_bg'));
});
