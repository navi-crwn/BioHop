<?php

use App\Models\User;
use Hop\Bio\Models\BioPage;
use Hop\Bio\Support\UploadLimits;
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

test('the editor checks a file against the same limits as the server, and says the size in every language', function () {
    $page = BioPage::create(['user_id' => User::factory()->create()->id, 'slug' => 'limitpage', 'title' => 'Limits']);
    $html = $this->actingAs($page->user)->get('/bio/limitpage/edit')->assertOk()->getContent();
    preg_match('#id="bio-editor-config">(.*?)</script>#s', $html, $m);
    $uploads = json_decode($m[1], true)['uploads'];
    foreach (UploadLimits::KB as $kind => $kb) {
        expect($uploads['max'][$kind])->toBe($kb * 1024)
            ->and($uploads['tooBig'][$kind])->toContain(rtrim(rtrim(number_format($kb / 1024, 1), '0'), '.').' MB');
    }
    expect(uploadEditorJs())->not->toMatch('/file\.size > [0-9]/');
    foreach (['en', 'id', 'de', 'es', 'fr', 'ja', 'pt-BR', 'ru', 'zh-CN'] as $locale) {
        $strings = json_decode(file_get_contents(base_path("lang/{$locale}.json")), true);
        expect($strings['Pictures can be up to :size MB.'])->toContain(':size')
            ->and($strings['This file can be up to :size MB.'])->toContain(':size');
    }
});

test('every upload endpoint takes a file at its limit and refuses one over it with the size in the message', function (string $path, string $field, string $kind) {
    Storage::fake('public');
    $page = BioPage::create(['user_id' => User::factory()->create()->id, 'slug' => 'uploadpage', 'title' => 'Uploads']);
    $kb = UploadLimits::KB[$kind];
    $file = fn (int $size) => match ($kind) {
        'audio' => UploadedFile::fake()->createWithContent('a.mp3', "ID3\x03\x00\x00\x00\x00\x00\x00".str_repeat("\xFF\xFB\x90\x00", 2000))->size($size),
        'pdf' => UploadedFile::fake()->createWithContent('a.pdf', "%PDF-1.4\n%%EOF")->size($size),
        default => UploadedFile::fake()->image('p.jpg', 60, 60)->size($size),
    };
    $this->actingAs($page->user);
    $this->postJson("/bio/uploadpage/{$path}", [$field => $file($kb)])->assertOk();
    $this->postJson("/bio/uploadpage/{$path}", [$field => $file($kb + 1)])
        ->assertStatus(422)->assertJsonPath("errors.{$field}.0", UploadLimits::message($kind));
})->with([
    'block picture, background, carousel, cover' => ['upload-image', 'image', 'image'],
    'profile picture' => ['upload-avatar', 'avatar', 'avatar'],
    'thumbnail' => ['upload-thumbnail', 'thumbnail', 'thumbnail'],
    'icon' => ['upload-icon', 'icon', 'icon'],
    'QR logo' => ['upload-qr-logo', 'logo', 'logo'],
    'audio clip' => ['upload-media', 'file', 'audio'],
    'PDF' => ['upload-media', 'file', 'pdf'],
]);

test('on a server that takes smaller files, that smaller size is the limit and the text', function () {
    UploadLimits::$serverBytes = 2 * 1024 * 1024;
    try {
        expect(UploadLimits::kb('avatar'))->toBe(2048)
            ->and(UploadLimits::kb('logo'))->toBe(1024)
            ->and(UploadLimits::message('avatar'))->toBe('Pictures can be up to 2 MB.');
    } finally {
        UploadLimits::$serverBytes = null;
    }
});

test('a refused profile picture shows the reason even when the answer is not JSON', function () {
    expect(uploadEditorJs())->toContain("throw new Error(uploadError(data, 'avatar', res.status));");
});

test('an uploaded picture block has no file name caption', function () {
    $js = uploadEditorJs();

    expect($js)->not->toContain("title: file.name || '',");
});
