<?php

use App\Models\User;
use Hop\Bio\Models\BioLink;
use Hop\Bio\Models\BioPage;

/*
| BH2-04: video, spacer and divider blocks have editors that edit them (an address; a height; a style), and the block
| editor's header names the block ("Edit YouTube video"), not its raw type twice.
*/

function blocksPage(): BioPage
{
    return BioPage::create(['user_id' => User::factory()->create()->id, 'slug' => 'blockpage', 'title' => 'Blocks', 'is_published' => true]);
}

test('spacer height and divider style are saved and drawn on the page', function () {
    $page = blocksPage();
    $this->actingAs($page->user);

    $spacer = $this->postJson("/bio/{$page->slug}/links", ['type' => 'spacer', 'settings' => ['height' => 'lg']])->assertSuccessful()->json('link.id')
        ?? BioLink::where('type', 'spacer')->value('id');
    $this->postJson("/bio/{$page->slug}/links", ['type' => 'divider', 'settings' => ['style' => 'dots']])->assertSuccessful();
    $this->postJson("/bio/{$page->slug}/links", ['type' => 'spacer', 'settings' => ['height' => 'huge']])->assertUnprocessable();

    expect(BioLink::where('type', 'spacer')->first()->settings['height'])->toBe('lg')
        ->and(BioLink::where('type', 'divider')->first()->settings['style'])->toBe('dots');

    $html = $this->get('/b/blockpage')->assertOk()->getContent();
    expect($html)->toContain('class="spacer-block" aria-hidden="true" style="height: 56px;"')->toContain('class="divider-dots"');
});

test('a video block keeps its address and the editor offers a field for it', function () {
    $page = blocksPage();
    $this->actingAs($page->user);
    $this->postJson("/bio/{$page->slug}/links", ['type' => 'video', 'title' => 'Shop tour', 'embed_url' => 'https://vimeo.com/76979871'])->assertSuccessful();
    expect(BioLink::where('type', 'video')->value('embed_url'))->toBe('https://vimeo.com/76979871');

    $editor = file_get_contents(base_path('packages/bio/resources/views/editor/index.blade.php'));
    expect($editor)->toContain("x-if=\"editingBlock?.type === 'video'\"")->toContain('id="bfindex-video"')
        ->toContain("x-if=\"editingBlock?.type === 'spacer'\"")->toContain("x-if=\"editingBlock?.type === 'divider'\"")
        ->toContain("x-show=\"!['spacer', 'divider'].includes(editingBlock?.type)\"");
});

test('the block editor header names the block', function () {
    $editor = file_get_contents(base_path('packages/bio/resources/views/editor/index.blade.php'));
    $js = file_get_contents(base_path('resources/js/editor.js'));

    expect($editor)->toContain("x-text=\"'Edit ' + blockTypeName(editingBlock?.type, editingBlock?.brand)\"")
        ->not->toContain('<div class="text-xs editor-text-muted" x-text="editingBlock?.type"></div>')
        ->and($js)->toContain("youtube: 'YouTube video'")->toContain("spacer: 'space'");
});
