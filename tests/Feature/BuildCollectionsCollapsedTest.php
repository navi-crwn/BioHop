<?php

use App\Models\User;
use Hop\Bio\Models\BioLink;
use Hop\Bio\Models\BioPage;

/*
| The Build list keeps collections closed: their blocks show after "Show 13 blocks", and the open state is kept per
| collection in this browser (resources/js/open-collections.js, tested in tests/js/open-collections.test.mjs).
*/

it('hides the members of a closed collection and offers a toggle with the count', function () {
    $user = User::factory()->create();
    $page = BioPage::create(['user_id' => $user->id, 'slug' => 'colpage'.random_int(100, 999), 'title' => 'Shop', 'is_published' => true]);
    BioLink::create(['bio_page_id' => $page->id, 'type' => 'collection', 'title' => 'Menu', 'is_active' => true, 'order' => 0, 'settings' => ['layout' => 'stack']]);

    $html = $this->actingAs($user)->get(route('bio.edit', $page))->assertOk()->getContent();

    expect($html)->toContain('x-show="!hiddenInCollection(idx)"')
        ->toContain('@click="toggleCollection(item)"')
        ->toContain(':aria-expanded="isCollectionOpen(item).toString()"');
});

it('reads the open state from the browser and opens a collection a block is moved into', function () {
    $js = file_get_contents(resource_path('js/editor.js'));

    expect($js)->toContain("from './open-collections.js'")
        ->toContain('this.openCollections = loadOpenCollections(window.localStorage);')
        ->toContain('saveOpenCollections(window.localStorage, this.openCollections);')
        ->toContain('this.revealBlock(newBlock);')
        ->toContain('this.revealTaken(before);')
        ->toContain('this.setCollectionOpen(target, true);');
});

it('remembers each collection on its own (node tests)', function () {
    $node = trim((string) shell_exec('command -v node 2>/dev/null'));
    if ($node === '') {
        $this->markTestSkipped('node is not installed');
    }
    exec(escapeshellarg($node).' --test '.escapeshellarg(base_path('tests/js/open-collections.test.mjs')).' 2>&1', $out, $code);
    expect($code)->toBe(0, implode("\n", $out));
});

it('has the toggle words in every language', function () {
    foreach (['en', 'id', 'de', 'es', 'fr', 'ja', 'pt-BR', 'ru', 'zh-CN'] as $lang) {
        $d = json_decode(file_get_contents(base_path("lang/{$lang}.json")), true);
        foreach (['Show :count blocks', 'Hide :count blocks', 'Show 1 block', 'Hide 1 block'] as $key) {
            expect($d[$key] ?? '')->not->toBe('', "{$lang}: {$key}");
        }
    }
});
