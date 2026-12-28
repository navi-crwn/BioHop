<?php

/* A copy on somebody's own server: the other HOP apps show up when they are installed there, and hel.ink is never asked. */

use App\Bio\FamilyUrls;
use App\Bio\LinkHopClient;
use App\Bio\LinkHopUnavailable;
use App\Models\HopApp;
use App\Models\User;
use App\Support\FamilyApps;
use Hop\Bio\Models\BioPage;
use Hop\Ui\Apps;
use Illuminate\Support\Facades\Http;

function ownFamily(array $installed = []): void
{
    config(['app.url' => 'https://bio.example.test', 'hop.hub_url' => 'https://hub.example.test', 'hop-auth.hub_url' => 'https://hub.example.test', 'hop.public_url' => 'https://bio.example.test',
        'hop.apps.linkhop.url' => 'https://link.hel.ink', 'hop.apps.biohop.url' => 'https://bio.example.test']);
    foreach ($installed as $slug => $extra) {
        HopApp::create(['slug' => $slug, 'name' => ucfirst($slug), 'url' => "https://$slug.example.test", 'secret' => str_repeat('s', 40), ...$extra]);
    }
    FamilyApps::forget();
}
afterEach(fn () => FamilyApps::forget());

test('the app switcher lists every app that is installed there and no other', function () {
    // Older installers wrote LINKHOP_ENABLED=false, also when LinkHop came later.
    ownFamily(['linkhop' => [], 'notehop' => [], 'filehop' => [], 'payhop' => ['status' => 'off'], 'imperium' => ['hidden' => true]]);
    config(['hop.apps.linkhop.enabled' => false]);

    $page = $this->actingAs(User::factory()->create(['email_verified_at' => now()]))->get('/bio')->assertOk();

    foreach (['linkhop', 'notehop', 'filehop'] as $slug) {
        $page->assertSee("https://$slug.example.test/auth/sso");
    }
    $page->assertDontSee('payhop.example.test')->assertDontSee('imperium.example.test')->assertDontSee('link.hel.ink')->assertDontSee('note.hel.ink');
    expect(collect(Apps::all())->pluck('slug')->all())->toEqualCanonicalizing(['hub', 'linkhop', 'biohop', 'notehop', 'filehop'])
        ->and(config('hop.control_url'))->toBe('https://imperium.example.test')
        // Signing out goes past every app; the browser refuses a step that is not named here.
        ->and($page->headers->get('Content-Security-Policy'))->toMatch('~form-action [^;]*https://notehop\.example\.test~');
});

test('an address in .env goes before the one the hub has', function () {
    ownFamily(['notehop' => []]);
    config(['hop.apps.notehop.url' => 'https://notes.example.test']);
    FamilyApps::load();
    expect(config('hop.apps.notehop.url'))->toBe('https://notes.example.test');
});

test('nothing is looked up for a visitor of a bio page, nor on hel.ink', function () {
    ownFamily(['notehop' => []]);
    BioPage::create(['user_id' => User::factory()->create()->id, 'slug' => 'kopi', 'title' => 'Kopi', 'is_published' => true]);
    $this->get('/b/kopi')->assertOk();
    expect(config('hop.apps.notehop.url'))->toBe('https://note.hel.ink');

    config(['hop.hub_url' => 'https://hub.hel.ink']);
    $this->get('/about')->assertOk();
    expect(config('hop.apps.notehop.url'))->toBe('https://note.hel.ink');
});

test('"Shorten this URL" uses the LinkHop of this server and never sends a key to hel.ink', function () {
    Http::fake(['https://linkhop.example.test/*' => Http::response(['short_url' => 'https://linkhop.example.test/l/a', 'url' => 'https://example.com'], 201)]);
    ownFamily();
    FamilyApps::load();
    expect(fn () => app(LinkHopClient::class)->shorten('key', 'https://example.com'))->toThrow(LinkHopUnavailable::class);
    Http::assertNothingSent();

    ownFamily(['linkhop' => []]);
    FamilyApps::load();
    expect(app(LinkHopClient::class)->shorten('key', 'https://example.com')['short_url'])->toBe('https://linkhop.example.test/l/a')
        ->and(FamilyUrls::isFamily('https://linkhop.example.test/l/a'))->toBeTrue();
});

test('visitors are shown the support address of this server, in every language', function (string $lang) {
    config(['mail.addresses.support' => 'help@example.test']);
    foreach (['/contact', '/terms', '/privacy'] as $path) {
        $this->get("$path?lang=$lang")->assertSee('mailto:help@example.test', false)->assertDontSee('support@hel.ink');
    }
})->with(['en', 'id', 'de', 'es', 'fr', 'ja', 'pt-BR', 'ru', 'zh-CN']);

test('only hel.ink itself names the mailbox at hel.ink', function () {
    $support = function (array $env): string {
        $code = 'foreach (json_decode($argv[1], true) as $k => $v) { putenv("$k=$v"); $_ENV[$k] = $_SERVER[$k] = $v; } require $argv[2]."/vendor/autoload.php"; echo (require $argv[2]."/config/mail.php")["addresses"]["support"];';
        exec(implode(' ', array_map('escapeshellarg', [PHP_BINARY, '-r', $code, '--', json_encode($env + ['SUPPORT_EMAIL' => '', 'MAIL_FROM_ADDRESS' => 'pages@example.test']), base_path()])), $out);

        return implode('', $out);
    };
    expect($support(['APP_URL' => 'https://bio.hel.ink']))->toBe('support@hel.ink')
        ->and($support(['APP_URL' => 'https://bio.example.test']))->toBe('pages@example.test')
        ->and($support(['APP_URL' => 'https://nothel.ink']))->toBe('pages@example.test')
        ->and($support(['APP_URL' => 'https://bio.example.test', 'SUPPORT_EMAIL' => 'help@example.test']))->toBe('help@example.test');
});
