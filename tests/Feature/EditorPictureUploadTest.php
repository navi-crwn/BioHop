<?php

use App\Models\User;
use Hop\Bio\Models\BioPage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

/*
| Profile pictures and pictures in blocks: the editor's own size check matches what the server takes,
| a refused upload says why, and a new picture block does not show its file name under the picture.
*/

function uploadEditorJs(): string
{
    return file_get_contents(base_path('resources/js/editor.js'));
}

test('the server takes a profile picture over 2 MB', function () {
    Storage::fake('public');
    $page = BioPage::create(['user_id' => User::factory()->create()->id, 'slug' => 'avatarbig', 'title' => 'Big']);
    $this->actingAs($page->user);

    $this->postJson("/bio/{$page->slug}/upload-avatar", ['avatar' => UploadedFile::fake()->image('photo.jpg', 800, 800)->size(6000)])
        ->assertOk()->assertJsonPath('success', true);
});

test('the editor allows profile pictures up to the server limit of 8 MB', function () {
    $js = uploadEditorJs();

    expect($js)->toContain('file.size > 8 * 1024 * 1024')
        ->not->toContain('file.size > 2 * 1024 * 1024')
        ->not->toContain("'Avatar must be less than 2MB'");
});

test('the editor allows block pictures up to the server limit of 10 MB', function () {
    $js = uploadEditorJs();

    expect($js)->toContain('file.size > 10 * 1024 * 1024')
        ->not->toContain('file.size > 5 * 1024 * 1024')
        ->not->toContain("'Image size must be less than 5MB'");
});

test('the size message is translated', function () {
    $editor = file_get_contents(base_path('packages/bio/resources/views/editor/index.blade.php'));
    expect($editor)->toContain("'tooBig' => __('Pictures can be up to :size MB.')");
    foreach (['en', 'id', 'de', 'es', 'fr', 'ja', 'pt-BR', 'ru', 'zh-CN'] as $locale) {
        $strings = json_decode(file_get_contents(base_path("lang/{$locale}.json")), true);
        expect($strings)->toHaveKey('Pictures can be up to :size MB.');
        expect($strings['Pictures can be up to :size MB.'])->toContain(':size');
    }
});

test('a refused profile picture shows the reason even when the answer is not JSON', function () {
    expect(uploadEditorJs())->toContain("throw new Error(uploadError(data, 'avatar', res.status));");
});

test('an uploaded picture block has no file name caption', function () {
    $js = uploadEditorJs();

    expect($js)->not->toContain("title: file.name || '',");
});
