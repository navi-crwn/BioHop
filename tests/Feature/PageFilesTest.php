<?php

use App\Models\User;
use App\Support\BioLimits;
use Hop\Bio\Models\BioLink;
use Hop\Bio\Models\BioPage;
use Hop\Bio\Support\BioRevisions;
use Hop\Bio\Support\BioUploads;
use Hop\Safety\UrlGuard;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

/* Uploads stay while a page, a copy or a version that can be restored shows them, and go with the last of those. */

beforeEach(function () {
    BioLimits::save(['bio.max_pages_per_user' => 5]);
    Storage::fake('public');
    $this->user = User::factory()->create();
    $this->page = BioPage::create(['user_id' => $this->user->id, 'slug' => 'filespage', 'title' => 'F']);
    $this->actingAs($this->user);
});

function putUploads(string ...$files): void
{
    foreach ($files as $file) {
        Storage::disk('public')->put($file, 'x');
    }
}

test('deleting a page removes its cover, share picture, favicon and wallpaper, but not what a copy still shows', function () {
    $files = ['cover_image' => 'bio-images/cover.webp', 'og_image' => 'bio-images/og.webp', 'favicon' => 'bio-images/fav.webp', 'background_value' => 'bio-images/wall.webp'];
    putUploads(...array_values($files));
    $this->page->forceFill(array_map(fn ($file) => '/storage/'.$file, $files))->save();
    $this->post('/bio/filespage/duplicate')->assertRedirect();

    $this->delete('/bio/filespage')->assertRedirect();
    expect(Storage::disk('public')->allFiles())->toHaveCount(4);
    $this->delete('/bio/filespagecopy')->assertRedirect();
    expect(Storage::disk('public')->allFiles())->toBe([]);
});

test('a version that is restored has its pictures, and they go when the last version that names them goes', function () {
    putUploads('avatars/old.webp', 'bio-images/slide.webp', 'bio-images/cover.webp');
    $this->page->forceFill(['avatar_url' => 'avatars/old.webp', 'cover_image' => '/storage/bio-images/cover.webp'])->save();
    $block = $this->page->links()->create(['type' => 'carousel', 'title' => 'C', 'settings' => ['images' => [['url' => '/storage/bio-images/slide.webp']]], 'order' => 0, 'is_active' => true]);
    $version = BioRevisions::snapshot($this->page, 'Before');

    $this->putJson('/bio/filespage', ['avatar_url' => null, 'cover_image' => null])->assertOk();
    $this->deleteJson("/bio/filespage/links/{$block->id}")->assertSuccessful();
    expect(Storage::disk('public')->allFiles())->toHaveCount(3)
        ->and(BioUploads::ofPage($this->page->fresh()))->toEqualCanonicalizing(['avatars/old.webp', 'bio-images/slide.webp', 'bio-images/cover.webp']);

    $this->postJson("/bio/filespage/revisions/{$version->id}/restore")->assertOk();
    expect($this->page->fresh()->avatar_url)->toBe('avatars/old.webp');

    $this->putJson('/bio/filespage', ['avatar_url' => null, 'cover_image' => null])->assertOk();
    $this->page->links()->get()->each->delete();
    foreach (range(1, BioRevisions::KEEP) as $ignored) {
        BioRevisions::snapshot($this->page);
    }
    expect(Storage::disk('public')->allFiles())->toBe([]);
});

test('deleting a page removes the pictures only its versions still named', function () {
    putUploads('avatars/old.webp');
    $this->page->forceFill(['avatar_url' => 'avatars/old.webp'])->save();
    BioRevisions::snapshot($this->page);
    $this->page->forceFill(['avatar_url' => null])->save();
    $this->delete('/bio/filespage')->assertRedirect();
    expect(Storage::disk('public')->allFiles())->toBe([])->and(DB::table('bio_revisions')->count())->toBe(0);
});

test('shrinking old pictures renames them in the versions too', function () {
    $picture = imagecreatetruecolor(1200, 900);
    foreach (range(0, 3000) as $i) {
        imagesetpixel($picture, random_int(0, 1199), random_int(0, 899), random_int(0, 0xFFFFFF));
    }
    ob_start();
    imagepng($picture, null, 0);
    Storage::disk('public')->put('avatars/big.png', (string) ob_get_clean());
    $this->page->forceFill(['avatar_url' => 'avatars/big.png'])->save();
    $version = BioRevisions::snapshot($this->page);
    $this->artisan('bio:optimize-images', ['--apply' => true])->assertSuccessful();
    $named = json_decode($version->fresh()->snapshot, true)['page']['avatar_url'];
    expect($named)->toEndWith('.webp')->toBe($this->page->fresh()->avatar_url)
        ->and(Storage::disk('public')->allFiles())->toBe([$named]);
});

test('a wizard or import that breaks off leaves no half page, no held address and no picture', function (string $path, array $input) {
    app()->bind(UrlGuard::class, fn () => new class extends UrlGuard
    {
        protected function resolveHost(string $host): array
        {
            return ['93.184.216.34'];
        }
    });
    $picture = imagecreatetruecolor(50, 50);
    ob_start();
    imagepng($picture);
    Http::fake(['linktr.ee/*' => Http::response(file_get_contents(base_path('tests/Fixtures/linktree-page.html'))), '*' => Http::response((string) ob_get_clean(), 200, ['Content-Type' => 'image/png'])]);
    BioLink::creating(fn () => throw new RuntimeException('cut off'));
    try {
        $this->postJson($path, $input + ['slug' => 'half-page', 'title' => 'H'])->assertStatus(500);
    } finally {
        BioLink::flushEventListeners();
        BioLink::clearBootedModels();
    }
    expect(BioPage::where('slug', 'half-page')->exists())->toBeFalse()
        ->and(DB::table('bio_slug_holds')->where('slug', 'half-page')->exists())->toBeFalse()
        ->and(Storage::disk('public')->allFiles())->toBe([]);
    $this->postJson($path, $input + ['slug' => 'half-page', 'title' => 'H'])->assertSessionHasNoErrors();
    expect(BioPage::where('slug', 'half-page')->sole()->links()->count())->toBeGreaterThan(0);
})->with([
    'wizard' => ['/bio/wizard', ['links' => ['https://example.com']]],
    'import' => ['/bio/import', ['linktree' => 'linktr.ee/helenastudio']],
]);
