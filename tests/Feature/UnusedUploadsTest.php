<?php

use App\Http\Controllers\Api\HopBioController;
use App\Models\User;
use App\Support\BioLimits;
use App\Support\UnusedUploads;
use Hop\Bio\Models\BioLink;
use Hop\Bio\Models\BioPage;
use Hop\Bio\Support\BioUploads;
use Hop\Bio\Support\UploadLedger;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

beforeEach(function () {
    Storage::fake('public');
    Storage::fake('local');
});

/** A stored file, three days old unless said otherwise. */
function stored(string $directory = 'bio-images', int $hours = 72, ?string $name = null, int $bytes = 1000): string
{
    $path = $directory.'/'.($name ?? Str::random(40).'.webp');
    Storage::disk('public')->put($path, str_repeat('x', $bytes));
    touch(Storage::disk('public')->path($path), now()->subHours($hours)->getTimestamp());

    return $path;
}

function sweep(bool $delete = true): void
{
    BioLimits::save(['bio.sweep_uploads' => $delete]);
    test()->artisan('bio:uploads:sweep')->assertSuccessful();
}

/** Every place a file can be named. Each gets the path and puts it somewhere. */
dataset('places', [
    'avatar' => [fn ($page, $f) => $page->update(['avatar_url' => $f])],
    'avatar, old form' => [fn ($page, $f) => $page->update(['avatar_url' => '/storage/'.$f])],
    'avatar, full address' => [fn ($page, $f) => $page->update(['avatar_url' => 'https://bio.example/storage/'.$f.'?v=2'])],
    'cover' => [fn ($page, $f) => $page->update(['cover_image' => $f])],
    'share picture' => [fn ($page, $f) => $page->update(['og_image' => $f])],
    'favicon' => [fn ($page, $f) => $page->update(['favicon' => $f])],
    'background picture' => [fn ($page, $f) => $page->update(['background_image' => $f])],
    'background value' => [fn ($page, $f) => $page->update(['background_value' => "url('/storage/{$f}') center"])],
    'QR settings' => [fn ($page, $f) => $page->update(['qr_settings' => ['logo_url' => '/storage/'.$f]])],
    'custom CSS' => [fn ($page, $f) => $page->update(['custom_css' => ".a{background:url(/storage/{$f})}"])],
    'social links' => [fn ($page, $f) => $page->update(['social_links' => [['platform' => 'website', 'value' => 'https://bio.example/storage/'.$f]]])],
    'page text' => [fn ($page, $f) => $page->update(['bio' => 'see https://bio.example/storage/'.$f])],
    'thumbnail' => [fn ($page, $f) => $page->links()->first()->update(['thumbnail_url' => '/storage/'.$f])],
    'icon' => [fn ($page, $f) => $page->links()->first()->update(['custom_icon' => '/storage/'.$f])],
    'block content (picture, audio, PDF)' => [fn ($page, $f) => $page->links()->first()->update(['content' => $f])],
    'block address' => [fn ($page, $f) => $page->links()->first()->update(['url' => 'https://bio.example/storage/'.$f])],
    'HTML block' => [fn ($page, $f) => $page->links()->first()->update(['html_content' => '<img src="/storage/'.$f.'">'])],
    'carousel' => [fn ($page, $f) => $page->links()->first()->update(['settings' => ['images' => [['url' => '/storage/'.$f]]]])],
    'any other setting, nested' => [fn ($page, $f) => $page->links()->first()->update(['settings' => ['variants' => [['a' => ['b' => $f]]]]])],
    'URL-encoded' => [fn ($page, $f) => $page->links()->first()->update(['url' => 'https://x.example/?img='.rawurlencode('https://bio.example/storage/'.$f)])],
    'archived block' => [fn ($page, $f) => $page->links()->first()->update(['thumbnail_url' => $f, 'is_active' => false, 'archived_at' => now()])],
    'unpublished page' => [fn ($page, $f) => $page->update(['cover_image' => $f, 'is_published' => false])],
    'saved version' => [fn ($page, $f) => $page->revisions()->create(['snapshot' => json_encode(['page' => ['cover_image' => '/storage/'.$f], 'blocks' => []])])],
    'block in a saved version, unknown field' => [fn ($page, $f) => $page->revisions()->create(['snapshot' => json_encode(['blocks' => [['settings' => ['new' => $f]]]])])],
    'another table of the shared database' => [fn ($page, $f) => DB::table('domain_blacklist')->insert(['domain' => 'x.example', 'notes' => 'https://bio.example/storage/'.$f, 'created_at' => now(), 'updated_at' => now()])],
]);

test('a file named anywhere stays', function (Closure $place) {
    $page = indexablePage(User::factory()->create(), 'keepsit');
    $file = stored();
    $place($page, $file);
    $unused = stored();
    sweep();
    Storage::disk('public')->assertExists($file);
    Storage::disk('public')->assertMissing($unused);
})->with('places');

test('deleting a block or picture also looks at every one of those places', function (Closure $place, string $name) {
    $page = indexablePage(User::factory()->create(), 'keepstoo');
    $file = stored();
    $place($page, $file);
    BioUploads::deleteIfUnused($file);
    expect(Storage::disk('public')->exists($file))->toBe($name !== 'other');
})->with([
    'custom CSS' => [fn ($page, $f) => $page->update(['custom_css' => ".a{background:url(/storage/{$f})}"]), 'x'],
    'HTML block' => [fn ($page, $f) => $page->links()->first()->update(['html_content' => '<img src="/storage/'.$f.'">']), 'x'],
    'inside another address' => [fn ($page, $f) => $page->links()->first()->update(['url' => 'https://x.example/?img='.rawurlencode('/storage/'.$f)]), 'x'],
    'nowhere' => [fn ($page, $f) => null, 'other'],
]);

test('it only reports until the setting is on', function () {
    indexablePage(User::factory()->create(), 'reportonly');
    $file = stored();
    $this->artisan('bio:uploads:sweep')->expectsOutputToContain('1 unused')->assertSuccessful();
    Storage::disk('public')->assertExists($file);
    expect(Storage::disk('local')->get('bio-uploads-report.txt'))->toContain($file);
    sweep();
    Storage::disk('public')->assertMissing($file);
    Storage::disk('local')->assertExists('bio-trash/'.$file);
});

test('young files, unknown names and other folders are never touched', function () {
    indexablePage(User::factory()->create(), 'neverit');
    $keep = [stored('bio-images', 47), stored('bio-images', 0), stored('avatars', 900, 'official-biohop.png'), stored('avatars', 900, '12-abcDEF.jpg'), stored('avatars', 900, '.gitignore'), stored('elsewhere', 900)];
    $gone = [stored('bio-images', 49), stored('qr-logos', 900, uniqid().'.png'), stored('bio-files', 900, Str::random(40).'.pdf'), stored('bio-audio', 900, Str::random(40).'.mp3')];
    sweep();
    Storage::disk('public')->assertExists($keep);
    Storage::disk('public')->assertMissing($gone);
});

test('files of an account whose pages the hub already deleted go, and a file another page shares stays', function () {
    $gone = indexablePage(User::factory()->create(), 'hubgone');
    $other = indexablePage(User::factory()->create(), 'hubstays');
    $files = array_map(fn ($c) => stored(), array_flip(['cover_image', 'og_image', 'favicon', 'background_image', 'avatar_url']));
    $gone->update($files);
    $pdf = stored('bio-files', 72, Str::random(40).'.pdf');
    $gone->links()->first()->update(['content' => $pdf]);
    $other->update(['cover_image' => $files['cover_image']]);
    sweep(false);
    // the hub: straight in the database, no event of this app
    DB::table('bio_links')->where('bio_page_id', $gone->id)->delete();
    DB::table('bio_pages')->where('id', $gone->id)->delete();
    DB::table('users')->where('id', $gone->user_id)->delete();
    sweep();
    Storage::disk('public')->assertExists($files['cover_image']);
    unset($files['cover_image']);
    Storage::disk('public')->assertMissing([...array_values($files), $pdf]);
});

test('when the hub reports the deletion, the files on the account\'s list go at once', function () {
    $page = indexablePage(User::factory()->create(), 'hubtells');
    $file = stored('bio-images', 1);
    UploadLedger::add($page->user_id, $file, 'image');
    DB::table('bio_pages')->where('id', $page->id)->delete();
    app(HopBioController::class)->purgeAccount($page->user_id);
    Storage::disk('public')->assertMissing($file);
    expect(UploadLedger::used($page->user_id))->toBe(0);
});

test('a removed file comes back when something names it again, and is gone for good after 14 days', function () {
    $page = indexablePage(User::factory()->create(), 'trashback');
    [$back, $gone] = [stored(), stored()];
    sweep();
    Storage::disk('public')->assertMissing([$back, $gone]);
    $page->update(['cover_image' => $back]);
    sweep();
    Storage::disk('public')->assertExists($back);
    Storage::disk('local')->assertExists('bio-trash/'.$gone);
    touch(Storage::disk('local')->path('bio-trash/'.$gone), now()->subDays(15)->getTimestamp());
    sweep();
    Storage::disk('local')->assertMissing('bio-trash/'.$gone);
});

test('nothing is removed when something cannot be read', function () {
    indexablePage(User::factory()->create(), 'readfail');
    $file = stored();
    BioLimits::save(['bio.sweep_uploads' => true]);
    Schema::drop('bio_revisions');
    $this->artisan('bio:uploads:sweep')->assertFailed();
    Storage::disk('public')->assertExists($file);
});

test('nothing is removed when most files look unused, unless asked by hand', function () {
    indexablePage(User::factory()->create(), 'mostfiles');
    $files = array_map(fn () => stored(), range(1, 25));
    sweep();
    Storage::disk('public')->assertExists($files);
    $this->artisan('bio:uploads:sweep --force')->assertSuccessful();
    Storage::disk('public')->assertMissing($files);
});

test('a file put on a page while the job runs stays', function () {
    $page = indexablePage(User::factory()->create(), 'racing');
    $file = stored();
    $found = UnusedUploads::find();
    expect($found['unused'])->toHaveKey($file);
    $page->update(['cover_image' => $file]);
    expect(UnusedUploads::remove($file))->toBeFalse();
    Storage::disk('public')->assertExists($file);
});

test('hundreds of pages with files, versions and copies lose nothing', function () {
    $user = User::factory()->create();
    $used = [];
    foreach (range(1, 120) as $i) {
        $page = BioPage::create(['user_id' => $user->id, 'slug' => 'many'.$i, 'title' => 'x', 'theme' => 'default', 'cover_image' => $used[] = stored()]);
        BioLink::create(['bio_page_id' => $page->id, 'type' => 'carousel', 'title' => 'x', 'order' => 1, 'settings' => ['images' => [['url' => '/storage/'.($used[] = stored())], ['url' => '/storage/'.($used[] = stored())]]]]);
        $page->revisions()->create(['snapshot' => json_encode(['page' => ['og_image' => $used[] = stored()]])]);
    }
    $unused = array_map(fn () => stored(), range(1, 60));
    sweep();
    Storage::disk('public')->assertExists($used);
    Storage::disk('public')->assertMissing($unused);
    expect(UploadLedger::used($user->id))->toBe(480 * 1000);
});

// ---- total per account, throttle, verified address ----

test('an account cannot store more than its total, on any upload address, and loses nothing', function (string $path, string $field, Closure $file) {
    $page = indexablePage(User::factory()->create(), 'totalpage');
    $old = stored('bio-images', 72, null, 2 * 1048576);
    $page->update(['cover_image' => $old]);
    BioLimits::save(['bio.upload_total_mb' => 1]);
    sweep(false); // finds the owner of files from before the list
    $before = Storage::disk('public')->allFiles();
    $this->actingAs($page->user)->post('/bio/totalpage/'.$path, [$field => $file()], ['Accept' => 'application/json'])
        ->assertStatus(422)->assertJsonValidationErrors($field);
    expect(Storage::disk('public')->allFiles())->toBe($before);
    $this->get('/bio')->assertOk()->assertSee('data-uploads-note', false)->assertSee('2 MB');
    BioLimits::save(['bio.upload_total_mb' => 0]);
    $this->post('/bio/totalpage/'.$path, [$field => $file()], ['Accept' => 'application/json'])->assertOk();
    $this->get('/bio')->assertDontSee('data-uploads-note', false);
})->with([
    ['upload-image', 'image', fn () => UploadedFile::fake()->image('a.jpg')],
    ['upload-avatar', 'avatar', fn () => UploadedFile::fake()->image('a.jpg')],
    ['upload-thumbnail', 'thumbnail', fn () => UploadedFile::fake()->image('a.jpg')],
    ['upload-icon', 'icon', fn () => UploadedFile::fake()->image('a.png')],
    ['upload-qr-logo', 'logo', fn () => UploadedFile::fake()->image('a.png')],
    ['upload-media', 'file', fn () => UploadedFile::fake()->createWithContent('a.pdf', "%PDF-1.4\n%%EOF")],
]);

test('a QR picture sent with a page counts too', function () {
    $page = indexablePage(User::factory()->create(), 'qrtotal');
    $page->update(['cover_image' => stored('bio-images', 72, null, 2 * 1048576)]);
    BioLimits::save(['bio.upload_total_mb' => 1]);
    sweep(false);
    $png = 'data:image/png;base64,'.base64_encode(UploadedFile::fake()->image('a.png')->getContent());
    $this->actingAs($page->user)->putJson('/bio/qrtotal', ['qr_settings' => ['image' => $png]])->assertStatus(422);
    expect(Storage::disk('public')->allFiles('qr-logos'))->toBe([]);
});

test('uploads need a verified address', function (string $path) {
    $page = indexablePage(User::factory()->create(['email_verified_at' => null]), 'unverified');
    $this->actingAs($page->user)->postJson('/bio/unverified/'.$path)->assertForbidden();
})->with(['upload-image', 'upload-media', 'upload-avatar', 'upload-thumbnail', 'upload-icon', 'upload-qr-logo']);

test('uploads are limited per account, all addresses together, and nothing else shares the counter', function () {
    config(['bio.upload_rate' => 3]);
    $page = indexablePage(User::factory()->create(), 'throttled');
    $other = indexablePage(User::factory()->create(), 'nothrottle');
    $send = fn ($p, $path, $field) => $this->actingAs($p->user)->post("/bio/{$p->slug}/{$path}", [$field => UploadedFile::fake()->image('a.png')], ['Accept' => 'application/json']);
    $send($page, 'upload-image', 'image')->assertOk();
    $send($page, 'upload-icon', 'icon')->assertOk();
    $send($page, 'upload-thumbnail', 'thumbnail')->assertOk();
    $send($page, 'upload-image', 'image')->assertStatus(429)->assertJsonPath('message', 'Too many uploads in a short time. Try again in 10 minutes.');
    $this->putJson('/bio/throttled', ['title' => 'Still works'])->assertOk();
    $send($other, 'upload-image', 'image')->assertOk();
});

test('a member removes their own unused files, only those, and only what is still unused', function () {
    $user = User::factory()->create();
    $page = indexablePage($user, 'cleanup');
    [$used, $again, $unused, $foreign] = [stored(), stored(), stored(), stored()];
    foreach ([$used, $again, $unused] as $f) {
        UploadLedger::add($user->id, $f, 'image');
    }
    UploadLedger::add(User::factory()->create()->id, $foreign, 'image');
    $page->update(['cover_image' => $used]);
    sweep(false);
    expect(DB::table('bio_uploads')->whereNotNull('unused_since')->count())->toBe(3);
    $page->update(['og_image' => $again]);
    $this->actingAs($user)->post('/bio/uploads/clean')->assertRedirect('/bio');
    Storage::disk('public')->assertExists([$used, $again, $foreign]);
    Storage::disk('public')->assertMissing($unused);
    expect(UploadLedger::used($user->id))->toBe(2000);
});

test('Imperium shows and changes both settings', function () {
    sweep(false);
    BioLimits::save(['bio.sweep_uploads' => true, 'bio.upload_total_mb' => 50]);
    $rows = collect(app(HopBioController::class)->settings()->getData(true)['data'])->keyBy('key');
    expect($rows['bio.sweep_uploads']['value'])->toBeTrue()->and($rows['bio.sweep_uploads']['default'])->toBeFalse()
        ->and($rows['bio.sweep_uploads']['description'])->toContain('Laporan terakhir')->and($rows['bio.upload_total_mb']['value'])->toBe(50);
});

test('a text that looks like a folder, a strange or a very long name does not stop the job or delete anything', function () {
    $page = indexablePage(User::factory()->create(), 'oddnames');
    $good = stored();
    stored('avatars');
    $odd = ['avatars/..', 'avatars/.', 'bio-images/../avatars', 'avatars/'.str_repeat('a', 300).'.webp', "avatars/\u{202E}x.webp", 'avatars/a b.webp'];
    $page->update(['cover_image' => $good, 'bio' => implode(' ', $odd)]);
    foreach ($odd as $i => $text) {
        BioLink::create(['bio_page_id' => $page->id, 'type' => 'text', 'title' => 'x', 'content' => $text, 'order' => 10 + $i]);
    }
    sweep();
    Storage::disk('public')->assertExists($good);
    expect(DB::table('bio_uploads')->pluck('path')->all())->toBe([$good]);
    foreach ($odd as $text) {
        BioUploads::deleteIfUnused($text);
    }
    $this->actingAs($page->user)->delete('/bio/oddnames')->assertRedirect();
    expect(Storage::disk('public')->directories())->toContain('avatars', 'bio-images');
});
