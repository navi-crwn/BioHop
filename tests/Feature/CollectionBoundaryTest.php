<?php

use App\Models\User;
use Hop\Bio\Models\BioLink;
use Hop\Bio\Models\BioPage;

/*
| BH2-03: a collection shows where it ends, and inside a grid only link buttons are tiles: a carousel (or any other
| block) takes the whole row instead of a thin strip.
*/

test('in a grid collection only link buttons are tiles; everything else spans the row', function () {
    $page = BioPage::create(['user_id' => User::factory()->create()->id, 'slug' => 'gridpage', 'title' => 'Grid', 'is_published' => true]);
    BioLink::create(['bio_page_id' => $page->id, 'type' => 'collection', 'title' => 'Best sellers', 'settings' => ['layout' => 'grid'], 'order' => 1, 'is_active' => true]);
    BioLink::create(['bio_page_id' => $page->id, 'type' => 'link', 'title' => 'Roti', 'url' => 'https://example.com/roti', 'order' => 2, 'is_active' => true]);

    $html = $this->get('/b/gridpage')->assertOk()->getContent();
    expect($html)->toContain('.layout-grid .bio-collection-body > :not(.link-block) { grid-column: 1 / -1; }')
        ->toContain('<section class="bio-collection layout-grid">');
});

test('the editor marks the end of a collection and explains what belongs to it', function () {
    $links = file_get_contents(base_path('packages/bio/resources/views/editor/links-tab.blade.php'));
    $css = file_get_contents(base_path('resources/css/editor.css'));
    $editor = file_get_contents(base_path('packages/bio/resources/views/editor/index.blade.php'));

    expect($links)->toContain(":data-collection-end=\"collectionOf(idx) ? 'End of ' +")
        // the block row's class binding stays one attribute (a stray quote broke every block row's Alpine binding)
        ->toContain(':class="{ \'opacity-50\': item && !item.is_active')->not->toContain('=""{')
        ->and($css)->toContain('.block-item.in-collection.is-last-member::after { content: attr(data-collection-end)')
        ->and($editor)->toContain('a dashed "End of" line marks where the group stops');
});

test('a line divider right after a collection does not draw a second line', function () {
    $page = BioPage::create(['user_id' => User::factory()->create()->id, 'slug' => 'divpage', 'title' => 'Divider', 'is_published' => true]);
    BioLink::create(['bio_page_id' => $page->id, 'type' => 'collection', 'title' => 'Menu', 'order' => 1, 'is_active' => true]);
    BioLink::create(['bio_page_id' => $page->id, 'type' => 'link', 'title' => 'Roti', 'url' => 'https://example.com/roti', 'order' => 2, 'is_active' => true]);
    BioLink::create(['bio_page_id' => $page->id, 'type' => 'divider', 'order' => 3, 'is_active' => true]);
    BioLink::create(['bio_page_id' => $page->id, 'type' => 'link', 'title' => 'Kopi', 'url' => 'https://example.com/kopi', 'order' => 4, 'is_active' => true]);
    BioLink::create(['bio_page_id' => $page->id, 'type' => 'divider', 'order' => 5, 'is_active' => true]);
    BioLink::create(['bio_page_id' => $page->id, 'type' => 'link', 'title' => 'Teh', 'url' => 'https://example.com/teh', 'order' => 6, 'is_active' => true]);

    $html = $this->get('/b/divpage')->assertOk()->getContent();
    // The collection's own bottom line ends it; the divider between Kopi and Teh still draws.
    expect(substr_count($html, '<div class="divider-block" role="separator"'))->toBe(1)
        ->and(strpos($html, 'Kopi'))->toBeLessThan(strpos($html, '<div class="divider-block" role="separator"'));
});
