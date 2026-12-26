<?php

use App\Models\User;
use Hop\Bio\Models\BioLink;
use Hop\Bio\Models\BioPage;

/*
| Prices and goal amounts carry their currency and thousands separators: rupiah always reads "Rp 65.000" (also on an
| English page), other currencies follow the page language.
*/

test('rupiah is written Rp 65.000 in every language', function (string $lang) {
    app()->setLocale($lang);

    expect(BioLink::money(65000, 'IDR'))->toBe('Rp 65.000')->and(BioLink::money(7500000, 'idr'))->toBe('Rp 7.500.000');
})->with(['en', 'id', 'de', 'ja']);

test('other currencies follow the page language, with cents', function () {
    app()->setLocale('en');
    expect(BioLink::money(1234.5, 'USD'))->toBe('$1,234.50');
    app()->setLocale('de');
    expect(BioLink::money(1234.5, 'EUR'))->toBe('1.234,50 €');
});

test('a product price and a goal bar on the public page', function () {
    $page = BioPage::create(['user_id' => User::factory()->create()->id, 'slug' => 'rinabakery', 'title' => 'Rina', 'is_published' => true]);
    BioLink::create(['bio_page_id' => $page->id, 'type' => 'product', 'title' => 'Roti', 'url' => 'https://example.com/roti', 'settings' => ['price' => 65000, 'currency' => 'IDR'], 'order' => 1, 'is_active' => true]);
    BioLink::create(['bio_page_id' => $page->id, 'type' => 'goal', 'title' => 'Oven baru', 'settings' => ['current' => 7500000, 'target' => 20000000, 'unit' => 'IDR'], 'order' => 2, 'is_active' => true]);

    $html = $this->get('/b/rinabakery?lang=en')->assertOk()->getContent();
    expect($html)->toContain('Rp 65.000')->toContain('Rp 7.500.000 of Rp 20.000.000')->not->toContain('7,500,000 IDR');
});

test('a goal with another unit keeps the unit and the page language separators', function () {
    app()->setLocale('id');
    $goal = new BioLink(['type' => 'goal', 'settings' => ['unit' => 'kg']]);

    expect($goal->goalAmount(12500))->toBe('12.500 kg');
});

test('the editor preview formats goal amounts the same way', function () {
    $preview = file_get_contents(base_path('packages/bio/resources/views/editor/preview.blade.php'));

    expect($preview)->toContain("goalAmount(block, block.settings?.current) + ' / ' + goalAmount(block, block.settings?.target)")
        ->toContain("cur === 'IDR' ? 'id-ID'");
});
