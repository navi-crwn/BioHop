<?php

use App\Models\User;
use Hop\Bio\Jobs\PurgeEdgeCache;
use Hop\Bio\Models\BioPage;
use Hop\Bio\Support\ImageOptimizer;
use Hop\Bio\Support\PictureData;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;

/*
| A phone writes the place into the pictures it takes. BioHop publishes the file, so that has to go, also from a picture
| that is kept as it was sent. MARK stands for the position in every place a file can have it.
*/

const MARK = 'GPS-6.2088,106.8456';

/** A real picture of 6 by 4 dots in this format, with MARK wherever the format has room for notes. */
function markedPicture(string $format, int $orientation = 1): string
{
    $img = imagecreatetruecolor(6, 4);
    imagefilledrectangle($img, 0, 0, 2, 3, imagecolorallocate($img, 220, 30, 40));
    ob_start();
    match ($format) {
        'jpg' => imagejpeg($img, null, 95), 'png' => imagepng($img), 'gif' => imagegif($img), 'webp' => imagewebp($img),
    };
    $b = (string) ob_get_clean();
    $exif = "Exif\0\0MM\0\x2A\0\0\0\x08\0\x01\x01\x12\0\x03\0\0\0\x01\0".chr($orientation)."\0\0\0\0\0\0".MARK;
    $part = fn (string $marker, string $data) => "\xFF".$marker.pack('n', strlen($data) + 2).$data;
    $chunk = fn (string $type, string $data) => pack('N', strlen($data)).$type.$data.pack('N', crc32($type.$data));
    $riff = fn (string $type, string $data) => $type.pack('V', strlen($data)).$data.(strlen($data) % 2 ? "\0" : '');

    return match ($format) {
        'jpg' => "\xFF\xD8".$part("\xE1", $exif).$part("\xE1", 'http://ns.adobe.com/xap/1.0/'."\0".MARK).$part("\xED", MARK).$part("\xFE", MARK)
            .$part("\xE2", "ICC_PROFILE\0\x01\x01colours").substr($b, 2).'behind the picture '.MARK,
        'png' => substr($b, 0, 33).$chunk('eXIf', substr($exif, 6)).$chunk('tEXt', "Comment\0".MARK).$chunk('sRGB', "\0").substr($b, 33).MARK,
        'gif' => substr($b, 0, $at = 13 + 3 * (2 << (ord($b[10]) & 7)))."\x21\xFE".chr(strlen(MARK)).MARK."\0\x21\xFF\x0BXMP DataXMP".chr(strlen(MARK)).MARK."\0"
            ."\x21\xFF\x0BNETSCAPE2.0\x03\x01\0\0\0".substr($b, $at).MARK,
        'webp' => 'RIFF'.pack('V', strlen($all = 'WEBP'.$riff('VP8X', "\x0C\0\0\0\x05\0\0\x03\0\0").substr($b, 12).$riff('EXIF', $exif).$riff('XMP ', MARK))).$all.MARK,
    };
}

function pixelsOf(string $bytes): array
{
    $img = imagecreatefromstring($bytes);
    $out = [imagesx($img), imagesy($img)];
    for ($i = 0; $i < 24; $i++) {
        $out[] = imagecolorsforindex($img, imagecolorat($img, $i % $out[0], intdiv($i, $out[0])));
    }

    return $out;
}

function sentPicture(string $format, string $bytes): UploadedFile
{
    file_put_contents($path = tempnam(sys_get_temp_dir(), 'pd').'.'.$format, $bytes);

    return new UploadedFile($path, 'photo.'.$format, null, null, true);
}

dataset('formats', ['jpg', 'png', 'gif', 'webp']);

test('the place goes and the picture stays the same, dot for dot', function (string $format) {
    $sent = markedPicture($format);
    $clean = PictureData::strip($sent);
    expect($sent)->toContain(MARK)->and($clean)->not->toContain(MARK)->not->toContain('XMP')
        ->and(pixelsOf($clean))->toBe(pixelsOf($sent))
        ->and(PictureData::strip($clean))->toBe($clean);
    $kept = ['jpg' => 'ICC_PROFILE', 'png' => 'sRGB', 'gif' => 'NETSCAPE2.0', 'webp' => 'VP8X'][$format];
    expect($clean)->toContain($kept);
})->with('formats');

test('a file that cannot be followed is not called clean', function () {
    expect(PictureData::strip('hello'))->toBeNull()
        ->and(PictureData::strip(substr(markedPicture('png'), 0, 60)))->toBeNull()
        ->and(PictureData::strip("\xFF\xD8\xFF\xE1\xFF\xFFshort"))->toBeNull()
        ->and(PictureData::strip('GIF89a'))->toBeNull()
        ->and(PictureData::strip("RIFF\x04\0\0\0WEBP"))->toBeNull();
});

test('no upload keeps the place', function (string $url, string $field, string $format) {
    Storage::fake('public');
    $user = User::factory()->create();
    BioPage::create(['user_id' => $user->id, 'slug' => 'placed', 'title' => 'T']);
    $this->actingAs($user)->post("/bio/placed/{$url}", [$field => sentPicture($format, markedPicture($format))], ['Accept' => 'application/json'])->assertOk();
    $files = Storage::disk('public')->allFiles();
    expect($files)->toHaveCount(1);
    $stored = Storage::disk('public')->get($files[0]);
    expect($stored)->not->toContain(MARK)->and(array_slice(pixelsOf($stored), 0, 2))->toBe([6, 4]);
})->with([
    'avatar' => ['upload-avatar', 'avatar'],
    'image' => ['upload-image', 'image'],
    'thumbnail' => ['upload-thumbnail', 'thumbnail'],
    'icon' => ['upload-icon', 'icon'],
    'qr logo' => ['upload-qr-logo', 'logo'],
])->with('formats');

test('a QR logo inside the settings loses the place too', function () {
    Storage::fake('public');
    $user = User::factory()->create();
    $page = BioPage::create(['user_id' => $user->id, 'slug' => 'placed', 'title' => 'T']);
    $this->actingAs($user)->putJson('/bio/placed', ['qr_settings' => ['image' => 'data:image/jpeg;base64,'.base64_encode(markedPicture('jpg'))]])->assertOk();
    $file = substr($page->fresh()->qr_settings['image'], strlen('/storage/'));
    expect(Storage::disk('public')->get($file))->not->toContain(MARK);
});

test('a picture that cannot be read is refused in plain words', function () {
    Storage::fake('public');
    $user = User::factory()->create();
    BioPage::create(['user_id' => $user->id, 'slug' => 'placed', 'title' => 'T']);
    $broken = substr(markedPicture('png'), 0, 60).str_repeat('x', 40);
    $this->actingAs($user)->post('/bio/placed/upload-image', ['image' => sentPicture('png', $broken)], ['Accept' => 'application/json'])
        ->assertStatus(422)->assertJsonPath('errors.image.0', 'This picture cannot be read. Save it as JPG or PNG and try again.');
    expect(Storage::disk('public')->allFiles())->toBe([]);
});

test('a photo is stored upright, however the camera was held', function (int $orientation) {
    Storage::fake('public');
    // the red side is at the left when the picture is upright; the camera wrote it down turned
    $upright = imagecreatetruecolor(60, 40);
    imagefilledrectangle($upright, 0, 0, 14, 39, $red = imagecolorallocate($upright, 220, 30, 40));
    imagefilledrectangle($upright, 0, 0, 59, 9, imagecolorallocate($upright, 30, 200, 60));
    $img = $upright;
    if (in_array($orientation, [5, 6, 7, 8], true)) {
        $img = imagerotate($upright, in_array($orientation, [5, 8], true) ? -90 : 90, 0);
    }
    $orientation === 3 && $img = imagerotate($upright, 180, 0);
    in_array($orientation, [2, 5, 7], true) && imageflip($img, IMG_FLIP_HORIZONTAL);
    $orientation === 4 && imageflip($img, IMG_FLIP_VERTICAL);
    ob_start();
    imagejpeg($img, null, 95);
    $b = (string) ob_get_clean();
    $exif = "Exif\0\0II\x2A\0\x08\0\0\0\x01\0\x12\x01\x03\0\x01\0\0\0".chr($orientation)."\0\0\0\0\0\0\0";
    $sent = "\xFF\xD8\xFF\xE1".pack('n', strlen($exif) + 2).$exif.substr($b, 2);

    $got = imagecreatefromstring(Storage::disk('public')->get(ImageOptimizer::store(sentPicture('jpg', $sent), 'bio-images')));
    $colour = fn (int $x, int $y) => imagecolorsforindex($got, imagecolorat($got, $x, $y));
    expect([imagesx($got), imagesy($got)])->toBe([60, 40])
        ->and($colour(5, 30)['red'])->toBeGreaterThan(150)
        ->and($colour(40, 4)['green'])->toBeGreaterThan(150)
        ->and($colour(40, 30)['red'])->toBeLessThan(60);
    // kept as it was sent, the browser still learns how to turn it
    expect(PictureData::orientation((string) PictureData::strip($sent)))->toBe($orientation);
})->with([1, 2, 3, 4, 5, 6, 7, 8]);

test('the command cleans what is already online, and a second run has nothing to do', function () {
    Storage::fake('public');
    Queue::fake();
    config(['services.cloudflare.zone_id' => 'zone', 'services.cloudflare.api_token' => 'token', 'app.url' => 'https://bio.test']);
    $disk = Storage::disk('public');
    foreach (['avatars/a.jpg' => 'jpg', 'bio-images/b.png' => 'png', 'bio-thumbnails/c.webp' => 'webp', 'bio-icons/d.gif' => 'gif', 'qr-logos/e.jpg' => 'jpg'] as $path => $format) {
        $disk->put($path, markedPicture($format));
    }
    $disk->put('bio-icons/clean.png', $clean = PictureData::strip(markedPicture('png')));
    $disk->put('avatars/odd.jpg', 'not a picture');
    $disk->put('bio-files/f.pdf', $pdf = '%PDF '.MARK);

    $this->artisan('bio:strip-picture-data')->expectsOutputToContain('5 of 7 pictures carry such data')->assertSuccessful();
    expect($disk->get('avatars/a.jpg'))->toContain(MARK);
    Queue::assertNothingPushed();

    $this->artisan('bio:strip-picture-data --apply')->expectsOutputToContain('avatars/odd.jpg: not a picture')->expectsOutputToContain('5 of 7 pictures cleaned')->assertSuccessful();
    foreach (['avatars/a.jpg', 'bio-images/b.png', 'bio-thumbnails/c.webp', 'bio-icons/d.gif', 'qr-logos/e.jpg'] as $path) {
        expect($disk->get($path))->not->toContain(MARK)->and(pixelsOf($disk->get($path)))->toHaveCount(26);
    }
    expect($disk->allFiles())->toHaveCount(8); // nothing half-written stays behind
    expect($disk->get('bio-icons/clean.png'))->toBe($clean)->and($disk->get('avatars/odd.jpg'))->toBe('not a picture')->and($disk->get('bio-files/f.pdf'))->toBe($pdf);
    Queue::assertPushed(PurgeEdgeCache::class, fn ($job) => in_array('https://bio.test/storage/avatars/a.jpg', $job->urls, true));

    $this->artisan('bio:strip-picture-data --apply')->expectsOutputToContain('0 of 7 pictures cleaned')->assertSuccessful();
});
