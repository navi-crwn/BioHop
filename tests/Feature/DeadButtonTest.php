<?php

use App\Models\User;
use App\Support\BioIndexability;
use Hop\Bio\Models\BioLink;
use Hop\Bio\Models\BioPage;

/*
| A link or app button without an address opens nothing. The editor makes a block only when its form is complete, so the
| endpoint refuses one without an address; a block from before that check stays editable and is left off the public page.
*/

function deadButtonPage(): BioPage
{
    return BioPage::create(['user_id' => User::factory()->create()->id, 'slug' => 'deadbutton', 'title' => 'Dead', 'is_published' => true]);
}

test('a new link or app block without an address is refused', function () {
    $page = deadButtonPage();
    $this->actingAs($page->user);
    foreach ([[], ['url' => null], ['url' => '']] as $address) {
        $this->postJson('/bio/deadbutton/links', ['type' => 'link', 'title' => 'Nowhere', ...$address])->assertStatus(422)->assertJsonValidationErrors('url');
    }
    $this->postJson('/bio/deadbutton/links', ['type' => 'app', 'title' => 'App', 'settings' => ['web' => '']])->assertStatus(422)->assertJsonValidationErrors('settings.web');
    expect($page->links()->count())->toBe(0);
    $this->postJson('/bio/deadbutton/links', ['type' => 'link', 'title' => 'Somewhere', 'url' => 'https://example.com'])->assertSuccessful();
    $this->postJson('/bio/deadbutton/links', ['type' => 'header', 'title' => 'A heading'])->assertSuccessful();
});

test('the address of a block cannot be taken away', function () {
    $page = deadButtonPage();
    $link = $page->links()->create(['type' => 'link', 'title' => 'Shop', 'url' => 'https://example.com', 'order' => 0, 'is_active' => true]);
    $this->actingAs($page->user)->putJson("/bio/deadbutton/links/{$link->getRouteKey()}", ['type' => 'link', 'title' => 'Shop', 'url' => null])->assertStatus(422)->assertJsonValidationErrors('url');
    expect($link->fresh()->url)->toBe('https://example.com');
});

test('an old block without an address is not drawn, not counted, and can still be edited', function () {
    $page = deadButtonPage();
    $dead = $page->links()->create(['type' => 'link', 'title' => 'Nowhere to go', 'url' => null, 'order' => 0, 'is_active' => true]);
    $page->links()->create(['type' => 'app', 'title' => 'App without a store', 'settings' => [], 'order' => 1, 'is_active' => true]);
    $page->links()->create(['type' => 'link', 'title' => 'Works fine', 'url' => 'https://example.com', 'order' => 2, 'is_active' => true]);
    $this->get('/b/deadbutton')->assertOk()->assertSee('Works fine')->assertDontSee('Nowhere to go')->assertDontSee('App without a store');
    expect($page->links()->tap(BioIndexability::countableBlocks())->where('type', 'link')->count())->toBe(1);

    $this->actingAs($page->user)->get('/bio/deadbutton/edit')->assertOk()->assertSee('Nowhere to go');
    // the editor sends the whole block back when it is switched off or renamed
    $this->putJson("/bio/deadbutton/links/{$dead->getRouteKey()}", ['type' => 'link', 'title' => 'Still nowhere', 'url' => null, 'is_active' => false])->assertSuccessful();
    expect($dead->fresh()->title)->toBe('Still nowhere');
    $this->putJson("/bio/deadbutton/links/{$dead->getRouteKey()}", ['type' => 'link', 'title' => 'Now somewhere', 'url' => 'https://example.com/a', 'is_active' => true])->assertSuccessful();
    auth()->logout();
    $this->get('/b/deadbutton')->assertSee('Now somewhere');
});

test('an app block opens with any of its addresses', function () {
    foreach (['web', 'ios', 'android'] as $key) {
        expect((new BioLink)->forceFill(['type' => 'app', 'settings' => [$key => 'https://example.com/app']])->isDeadButton())->toBeFalse();
    }
    expect((new BioLink)->forceFill(['type' => 'link', 'url' => 'javascript:alert(1)'])->isDeadButton())->toBeTrue()
        ->and((new BioLink)->forceFill(['type' => 'text'])->isDeadButton())->toBeFalse();
});
