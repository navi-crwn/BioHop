<?php

use App\Models\User;
use Hop\Bio\Models\BioLink;
use Hop\Bio\Models\BioPage;

/*
| What the editor counts on when a connection is slow or breaks, or when a page is open in two tabs: a block that is sent
| twice is made once, a lost answer is no conflict, and a change in another tab is never overwritten without asking.
| The editor's side is tested in tests/js/block-saves.test.mjs.
*/

function savesPage(): BioPage
{
    $user = User::factory()->create();
    test()->actingAs($user);

    return BioPage::create(['user_id' => $user->id, 'slug' => 'kopi-senja', 'title' => 'Kopi Senja', 'is_published' => true]);
}

test('a new block that is sent twice with the same key is made once', function () {
    $page = savesPage();
    $body = ['type' => 'header', 'title' => 'Menu', 'create_key' => 'abcdef0123456789'];
    $first = $this->postJson('/bio/kopi-senja/links', $body)->assertOk()->assertJson(['existing' => false]);
    $second = $this->postJson('/bio/kopi-senja/links', $body)->assertOk()->assertJson(['existing' => true]);

    expect($second->json('block.id'))->toBe($first->json('block.id'))->and($page->links()->count())->toBe(1);
    // the version it answers is the one the next save has to name
    $this->putJson('/bio/kopi-senja/links/'.$first->json('block.id'), ['title' => 'Menu 2', 'content_version' => $second->json('content_version')])->assertOk();

    $this->postJson('/bio/kopi-senja/links', ['create_key' => 'another0123456789'] + $body)->assertOk();
    $this->postJson('/bio/kopi-senja/links', ['type' => 'divider'])->assertOk(); // without a key as before
    expect($page->links()->count())->toBe(3);
});

test('a key counts for one page and not after its block was deleted', function () {
    savesPage();
    BioPage::create(['user_id' => auth()->id(), 'slug' => 'kopi-pagi', 'title' => 'Kopi Pagi']);
    $body = ['type' => 'header', 'title' => 'Menu', 'create_key' => 'abcdef0123456789'];
    $id = $this->postJson('/bio/kopi-senja/links', $body)->json('block.id');
    expect($this->postJson('/bio/kopi-pagi/links', $body)->assertOk()->json('existing'))->toBeFalse();
    $this->deleteJson("/bio/kopi-senja/links/{$id}")->assertOk();
    expect($this->postJson('/bio/kopi-senja/links', $body)->assertOk()->json('existing'))->toBeFalse();
});

test('a block of any kind that changed in another tab is not overwritten, and the answer holds it as it is now', function (string $type, array $extra) {
    $page = savesPage();
    $block = $page->links()->create(['type' => $type, 'title' => 'A', 'order' => 0, 'is_active' => true] + $extra);
    $seen = $block->fresh()->contentVersion();

    $this->putJson("/bio/kopi-senja/links/{$block->id}", ['title' => 'From tab one', 'content_version' => $seen])->assertOk();
    $answer = $this->putJson("/bio/kopi-senja/links/{$block->id}", ['title' => 'From tab two', 'content_version' => $seen])->assertStatus(409)
        ->assertJson(['conflict' => true, 'block' => ['id' => $block->id, 'title' => 'From tab one']]);
    expect($block->fresh()->title)->toBe('From tab one');

    // "keep mine": the same save, made from the version that was shown
    $this->putJson("/bio/kopi-senja/links/{$block->id}", ['title' => 'From tab two', 'content_version' => $answer->json('content_version')])->assertOk();
    expect($block->fresh()->title)->toBe('From tab two');
})->with([
    'link' => ['link', ['url' => 'https://example.com/a']],
    'heading' => ['header', []],
    'text' => ['text', ['content' => '<p>Hi</p>']],
    'goal' => ['goal', ['settings' => ['current' => 1, 'target' => 5]]],
]);

test('a tab whose own save was stored but never answered may save again', function () {
    $page = savesPage();
    $block = $page->links()->create(['type' => 'header', 'title' => 'A', 'order' => 0, 'is_active' => true]);
    $seen = $block->fresh()->contentVersion();
    $mine = ['X-Editor-Tab' => 'aaaaaaaaaaaa'];
    $other = ['X-Editor-Tab' => 'bbbbbbbbbbbb'];
    $url = "/bio/kopi-senja/links/{$block->id}";

    $this->putJson($url, ['title' => 'B', 'content_version' => $seen], $mine)->assertOk(); // the answer is lost
    $this->putJson($url, ['title' => 'C', 'content_version' => $seen], $other)->assertStatus(409);
    $this->putJson($url, ['title' => 'C', 'content_version' => $seen], $mine)->assertOk();
    // somebody else in between: a conflict again
    $now = $block->fresh()->contentVersion();
    $this->putJson($url, ['title' => 'D', 'content_version' => $now], $other)->assertOk();
    $this->putJson($url, ['title' => 'E', 'content_version' => $seen], $mine)->assertStatus(409);
    expect($block->fresh()->title)->toBe('D');
});

test('the same holds for the page and the order of its blocks', function () {
    $page = savesPage();
    $ids = collect(['A', 'B'])->map(fn ($t, $i) => $page->links()->create(['type' => 'header', 'title' => $t, 'order' => $i, 'is_active' => true])->id);
    $seen = $page->fresh()->updated_at->toJSON();
    $mine = ['X-Editor-Tab' => 'aaaaaaaaaaaa'];
    $order = ['links' => [['id' => $ids[1], 'order' => 0], ['id' => $ids[0], 'order' => 1]], 'base_updated_at' => $seen];

    $this->travel(5)->seconds();
    $this->putJson('/bio/kopi-senja', ['title' => 'New', 'base_updated_at' => $seen], $mine)->assertOk(); // the answer is lost
    $this->postJson('/bio/kopi-senja/links/reorder', $order)->assertStatus(409);
    $this->postJson('/bio/kopi-senja/links/reorder', $order, $mine)->assertOk();
    $this->putJson('/bio/kopi-senja', ['title' => 'Newer', 'base_updated_at' => $seen], $mine)->assertOk();
    $this->travel(5)->seconds();
    $this->putJson('/bio/kopi-senja', ['title' => 'Other tab', 'base_updated_at' => $page->fresh()->updated_at->toJSON()], ['X-Editor-Tab' => 'bbbbbbbbbbbb'])->assertOk();
    $this->putJson('/bio/kopi-senja', ['title' => 'Newest', 'base_updated_at' => $seen], $mine)->assertStatus(409);
    expect($page->fresh()->title)->toBe('Other tab');
});

test('moving a block does not count as changing it', function () {
    $page = savesPage();
    $block = $page->links()->create(['type' => 'product', 'title' => 'Shirt', 'order' => 0, 'is_active' => true]);
    $seen = $block->fresh()->contentVersion();
    $this->postJson('/bio/kopi-senja/links/reorder', ['links' => [['id' => $block->id, 'order' => 0]]])->assertOk();
    BioLink::whereKey($block->id)->update(['order' => 7]);
    $this->putJson("/bio/kopi-senja/links/{$block->id}", ['title' => 'Shirt 2', 'content_version' => $seen])->assertOk();
});

test('archiving and bringing back answer the version of the block', function () {
    $page = savesPage();
    $block = $page->links()->create(['type' => 'header', 'title' => 'A', 'order' => 0, 'is_active' => true]);
    foreach (['archive', 'restore'] as $action) {
        $version = $this->postJson("/bio/kopi-senja/links/{$block->id}/{$action}")->assertOk()->json('content_version');
        expect($version)->toBe($block->fresh()->contentVersion());
    }
});

test('a block or page that was deleted elsewhere is named in the member\'s language', function () {
    $page = savesPage();
    $block = $page->links()->create(['type' => 'header', 'title' => 'A', 'order' => 0]);
    $block->delete();
    $this->withCredentials()->withUnencryptedCookie('hop_lang', 'de');
    $this->putJson("/bio/kopi-senja/links/{$block->id}", ['title' => 'B'])->assertNotFound()
        ->assertExactJson(['gone' => 'block', 'message' => 'Diesen Block gibt es nicht mehr. Er wurde gelöscht.']);
    $page->delete();
    $this->putJson('/bio/kopi-senja', ['title' => 'B'])->assertNotFound()
        ->assertExactJson(['gone' => 'page', 'message' => 'Diese Seite gibt es nicht mehr. Sie wurde gelöscht.']);
});
