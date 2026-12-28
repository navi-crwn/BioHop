<?php

/*
| A block that has nothing to show stays off the page until something is filled in; the editor asks for it when saving.
*/

use App\Models\User;
use Hop\Bio\Models\BioLink;
use Hop\Bio\Models\BioPage;

test('an empty text, goal or contact card is not on the page', function () {
    $page = BioPage::create(['user_id' => User::factory()->create()->id, 'slug' => 'kopi-senja', 'title' => 'Kopi Senja', 'is_published' => true]);
    $add = fn (array $block) => $page->links()->create($block + ['title' => 'Judul '.$block['type'], 'is_active' => true, 'order' => 0]);
    $text = $add(['type' => 'text', 'content' => '<p>&nbsp;<br></p>']);
    $goal = $add(['type' => 'goal', 'settings' => ['current' => 0, 'target' => 0]]);
    $card = $add(['type' => 'vcard']);

    $this->get('/b/kopi-senja')->assertOk()->assertDontSee('<div class="text-block-styled"', false)->assertDontSee('Judul goal')->assertDontSee('downloadVCard"', false)->assertSee('No links yet');

    $text->update(['content' => 'Buka jam 9']);
    $goal->update(['settings' => ['current' => 0, 'target' => 50]]);
    $card->update(['vcard_phone' => '+628123']);
    $this->get('/b/kopi-senja')->assertOk()->assertSee('Buka jam 9')->assertSee('Judul goal')->assertSee('+628123');
});

test('a picture inside a text counts as something to show', function () {
    expect((new BioLink)->forceFill(['type' => 'text', 'content' => '<img src="https://example.com/a.png">'])->isEmptyBlock())->toBeFalse()
        ->and((new BioLink)->forceFill(['type' => 'divider'])->isEmptyBlock())->toBeFalse();
});
