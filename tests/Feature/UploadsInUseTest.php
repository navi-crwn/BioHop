<?php

use App\Models\User;
use Hop\Bio\Models\BioPage;
use Hop\Bio\Support\BioRevisions;
use Hop\Bio\Support\BioUploads;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/* A file that any page, block or version still names stays, however the name is written. Runs on SQLite and MariaDB. */

beforeEach(function () {
    Storage::fake('public');
    $this->mine = BioPage::create(['user_id' => User::factory()->create()->id, 'slug' => 'minepage', 'title' => 'M']);
    $this->other = BioPage::create(['user_id' => User::factory()->create()->id, 'slug' => 'otherpage', 'title' => 'O']);
});

function keepUploads(string ...$files): void
{
    foreach ($files as $file) {
        Storage::disk('public')->put($file, 'x');
    }
}

function usedForms(string $file): array
{
    return [
        'plain path' => $file,
        'stored address' => '/storage/'.$file,
        'full address' => 'https://bio.hel.ink/storage/'.$file,
        'address with a query' => 'https://bio.hel.ink/storage/'.$file.'?v=3&w=200#x',
        'encoded slash' => 'https://proxy.example.com/?u='.rawurlencode('https://bio.hel.ink/storage/'.$file),
        'inside HTML' => '<p>Hi</p><img src="/storage/'.$file.'" alt="x">',
        'inside CSS' => "linear-gradient(red, blue), url('/storage/{$file}') center",
    ];
}

dataset('forms', fn () => array_map(fn ($name) => [$name], array_keys(usedForms('x/y'))));

test('a file another account names in any column or JSON value is not deleted', function (string $form) {
    $places = [
        fn ($v) => DB::table('bio_pages')->where('id', $this->other->id)->update(['background_value' => $v]),
        fn ($v) => $this->other->forceFill(['qr_settings' => ['image' => $v]])->save(), // slashes written \/
        fn ($v) => DB::table('bio_pages')->where('id', $this->other->id)->update(['qr_settings' => json_encode(['image' => $v], JSON_UNESCAPED_SLASHES)]),
        fn ($v) => $this->other->links()->create(['type' => 'carousel', 'settings' => ['images' => [['url' => $v]]], 'order' => 0, 'is_active' => true]),
        fn ($v) => $this->other->links()->create(['type' => 'text', 'content' => $v, 'order' => 0, 'is_active' => true]),
        function ($v) {
            $this->other->forceFill(['bio' => $v])->save();
            $this->other->revisions()->create(['blocks_count' => 0, 'snapshot' => json_encode(['page' => ['og_image' => $v], 'blocks' => []])]);
            $this->other->forceFill(['bio' => null])->save();
        },
    ];
    foreach ($places as $i => $put) {
        $file = "qr-logos/aB3_x-{$i}.v2.png";
        Storage::disk('public')->put($file, 'x');
        $put(usedForms($file)[$form]);
        BioUploads::deleteIfUnused($file);
        BioUploads::deleteUnused(['/storage/'.$file]);
        Storage::disk('public')->assertExists($file);
        expect(BioUploads::isUsed($file))->toBeTrue()
            ->and(BioUploads::ofPage($this->other->fresh()))->toContain($file);
        DB::table('bio_links')->delete();
        DB::table('bio_revisions')->delete();
        DB::table('bio_pages')->where('id', $this->other->id)->update(['background_value' => null, 'qr_settings' => null]);
        BioUploads::deleteIfUnused($file);
        Storage::disk('public')->assertMissing($file);
    }
})->with('forms');

test('names with special characters are listed as used and never deleted', function (string $name) {
    $file = 'avatars/'.$name;
    Storage::disk('public')->put($file, 'x');
    $this->mine->forceFill(['avatar_url' => $file, 'qr_settings' => ['image' => 'https://bio.hel.ink/storage/avatars/'.rawurlencode($name)]])->save();
    expect(BioUploads::ofPage($this->mine->fresh()))->toContain($file);
    $this->mine->forceFill(['avatar_url' => null])->save();
    expect(BioUploads::ofPage($this->mine->fresh()))->toContain($file);
    BioUploads::deleteIfUnused($file);
    Storage::disk('public')->assertExists($file);
})->with(['foto saya (1).png', 'été & co.png', '100%_real.png', "it's.png", '写真.webp']);

test('saving a page keeps the QR logo it uses and one another account uses', function () {
    keepUploads('qr-logos/v.png', 'qr-logos/w.png', 'avatars/mine.webp');
    $this->mine->forceFill(['qr_settings' => ['image' => '/storage/qr-logos/v.png'], 'avatar_url' => 'avatars/mine.webp'])->save();
    $this->other->forceFill(['qr_settings' => ['image' => '/storage/qr-logos/w.png']])->save();
    $this->actingAs($this->mine->user)->putJson('/bio/minepage', ['title' => 'New', 'avatar_url' => null, 'background_value' => null])->assertOk();
    BioUploads::deleteUnused(['qr-logos/w.png']);
    expect(Storage::disk('public')->allFiles())->toContain('qr-logos/v.png', 'qr-logos/w.png');
});

test('bio:optimize-images rewrites every form, tells open editors, and leaves unsaved uploads alone', function () {
    $picture = imagecreatetruecolor(1200, 900);
    foreach (range(0, 3000) as $i) {
        imagesetpixel($picture, random_int(0, 1199), random_int(0, 899), random_int(0, 0xFFFFFF));
    }
    ob_start();
    imagepng($picture, null, 0);
    $png = (string) ob_get_clean();
    foreach (['bio-images/slide.png', 'bio-images/share.png', 'bio-images/coded.png', 'bio-images/unsaved.png'] as $file) {
        Storage::disk('public')->put($file, $png);
    }
    $this->mine->links()->create(['type' => 'carousel', 'settings' => ['images' => [['url' => '/storage/bio-images/slide.png']]], 'order' => 0, 'is_active' => true]);
    $version = BioRevisions::snapshot($this->mine);
    $this->other->forceFill(['og_image' => 'https://bio.hel.ink/storage/bio-images/share.png?v=2', 'footer_url' => 'https://x.example.com/?u=bio-images%2Fcoded.png'])->save();
    DB::table('bio_pages')->update(['updated_at' => now()->subDay()]);

    $this->artisan('bio:optimize-images', ['--apply' => true])->assertSuccessful();

    $slide = $this->mine->links()->sole()->settings['images'][0]['url'];
    expect($slide)->toEndWith('.webp')
        ->and(json_decode($version->fresh()->snapshot, true)['blocks'][0]['settings']['images'][0]['url'])->toBe($slide)
        ->and($this->other->fresh()->og_image)->toEndWith('.webp?v=2')
        ->and($this->mine->fresh()->updated_at->isToday())->toBeTrue();
    foreach ([$this->mine, $this->other] as $page) {
        $there = array_filter(BioUploads::ofPage($page->fresh()), fn ($f) => Storage::disk('public')->exists($f));
        expect($there)->not->toBe([]);
    }
    Storage::disk('public')->assertExists(str_replace('/storage/', '', $slide));
    Storage::disk('public')->assertExists(['bio-images/unsaved.png', 'bio-images/coded.png']);
    Storage::disk('public')->assertMissing(['bio-images/slide.png', 'bio-images/share.png']);
});
