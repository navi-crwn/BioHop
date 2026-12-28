<?php

use App\Console\Commands\UpdateGeoLite;
use App\Models\User;
use App\Services\GeoIpService;
use Hop\Bio\Contracts\GeoLookup;
use Hop\Bio\Models\BioClick;
use Hop\Bio\Models\BioLink;
use Hop\Bio\Models\BioPage;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/*
| A visitor's IP address goes to an outside service only when the operator switched that service on by name, and it is
| never written to the log or the cache.
*/
const VA_IP = '8.8.4.4';
const VA_SWITCHES = ['freeipapi', 'ipapico', 'ipinfo', 'abstractapi'];

function vaBlock(array $settings = []): BioLink
{
    $page = BioPage::create(['user_id' => User::factory()->create()->id, 'slug' => 'va'.uniqid(), 'title' => 'V', 'is_published' => true]);

    return BioLink::create(['bio_page_id' => $page->id, 'type' => 'link', 'title' => 'x', 'url' => 'https://example.com/va', 'order' => 1, 'is_active' => true, 'settings' => $settings]);
}

function vaRule(string $country): array
{
    return ['rules' => [['country' => $country, 'device' => 'any', 'os' => 'any', 'from' => '', 'to' => '', 'url' => 'https://example.com/there']]];
}

beforeEach(fn () => config([
    'services.geolite.city_db' => null, 'services.geolite.asn_db' => null, 'services.ipinfo.api_key' => 'k', 'services.abstractapi.api_key' => 'k',
]));

test('a click asks no outside service, also with a country rule and with keys filled in', function () {
    Http::fake();
    $block = vaBlock(vaRule('DE'));
    $this->withServerVariables(['REMOTE_ADDR' => VA_IP])->get('/b/click/'.$block->public_id)->assertRedirect('https://example.com/va');

    Http::assertNothingSent();
    expect($block->fresh()->click_count)->toBe(1)->and(BioClick::sole()->country)->toBeNull();
});

test('each service has its own switch and is asked only when that one is on', function (string $service, string $host) {
    Http::fake(['*' => Http::response(['countryCode' => 'DE', 'country' => 'DE', 'country_code' => 'DE'])]);
    config(['services.visitor_lookups.'.$service => true]);
    app(GeoLookup::class)->country(VA_IP);

    expect(collect(Http::recorded())->map(fn ($pair) => parse_url($pair[0]->url(), PHP_URL_HOST))->unique()->values()->all())->toBe([$host]);
})->with([['freeipapi', 'freeipapi.com'], ['ipapico', 'ipapi.co'], ['ipinfo', 'ipinfo.io'], ['abstractapi', 'ipgeolocation.abstractapi.com']]);

test('every switch is off in a fresh install and named in .env.example', function () {
    $env = file_get_contents(base_path('.env.example'));
    expect(array_keys(config('services.visitor_lookups')))->toBe(VA_SWITCHES)->and(array_filter(config('services.visitor_lookups')))->toBe([])
        ->and(preg_match_all('/^SEND_VISITOR_IP_TO_\w+=false$/m', $env))->toBe(count(VA_SWITCHES))->and($env)->not->toContain('GEOIP_WEB_PROVIDERS');
});

test('the address is in no log line, with every service on and failing, nor in the kept answer', function () {
    config(['services.visitor_lookups' => array_fill_keys(VA_SWITCHES, true)]);
    $lines = new ArrayObject;
    Log::listen(fn ($event) => $lines->append($event->message.' '.json_encode($event->context)));
    $fail = true;
    Http::fake(function ($request) use (&$fail) {
        return $fail ? throw new RuntimeException('cURL error 28 for '.$request->url()) : Http::response(['ip' => '8.8.8.8', 'ipAddress' => '8.8.8.8', 'countryCode' => 'DE']);
    });
    expect(app(GeoLookup::class)->country(VA_IP))->toBeNull()->and($lines->count())->toBeGreaterThan(0)
        ->and(implode("\n", $lines->getArrayCopy()))->not->toContain(VA_IP);

    $fail = false;
    cache()->flush();
    $kept = (new ReflectionMethod(GeoIpService::class, 'lookup'))->invoke(app(GeoIpService::class), '8.8.8.8');
    expect($kept)->not->toBeEmpty()->and(json_encode($kept))->not->toContain('8.8.8.8');
});

test('the country comes from Cloudflare when it is in front, and is not believed from anybody else', function () {
    Http::fake();
    TrustProxies::at(['173.245.48.5']);
    $visit = fn (BioLink $block, string $peer, string $country) => $this->withServerVariables(['REMOTE_ADDR' => $peer])
        ->withHeaders(['X-Forwarded-For' => VA_IP, 'CF-IPCountry' => $country])->get('/b/click/'.$block->public_id);
    foreach ([['173.245.48.5', 'DE', 'there', 'DE'], ['173.245.48.5', 'XX', 'va', null], ['173.245.48.5', 'T1', 'va', null], ['203.0.113.50', 'DE', 'va', null]] as [$peer, $country, $goes, $counted]) {
        $visit(vaBlock(vaRule('DE, AT')), $peer, $country)->assertRedirect('https://example.com/'.$goes);
        expect(BioClick::latest('id')->first()->country)->toBe($counted);
    }
    Http::assertNothingSent();
})->after(fn () => TrustProxies::flushState());

test('without Cloudflare the local file names the country, for the rule and for the count', function () {
    Http::fake();
    config(['services.geolite.city_db' => base_path('tests/fixtures/city-test.mmdb')]);
    $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.7'])->get('/b/click/'.vaBlock(vaRule('ID'))->public_id)->assertRedirect('https://example.com/there');
    expect(BioClick::sole()->country)->toBe('ID');
});

test('a referrer with a cut character or of endless length does not cost the click', function () {
    Http::fake();
    $block = vaBlock();
    $this->withServerVariables(['REMOTE_ADDR' => VA_IP])->withHeaders(['Referer' => 'https://example.org/'.str_repeat('é', 3000)."\xC3"])->get('/b/click/'.$block->public_id)->assertRedirect();
    $referrer = BioClick::sole()->referrer;
    expect(mb_strlen($referrer))->toBe(2000)->and(mb_check_encoding($referrer, 'UTF-8'))->toBeTrue()->and($block->fresh()->click_count)->toBe(1);
});

test('the location file is downloaded, checked and put in place; a broken download keeps the old one', function () {
    $file = storage_path('app/GeoLite2-City.mmdb');
    expect(is_file($file))->toBeFalse();
    config(['services.geolite.city_db' => $file, 'services.geolite.license_key' => null]);
    $good = gzencode(file_get_contents(base_path('tests/fixtures/city-test.mmdb')));
    try {
        Http::fake(['download.db-ip.com/*' => Http::sequence()->push('', 404)->push($good)->push(gzencode('half a file'))]);
        $this->artisan('geolite:update')->assertSuccessful();
        expect(sha1_file($file))->toBe(sha1_file(base_path('tests/fixtures/city-test.mmdb')));
        $this->artisan('geolite:update')->assertFailed();
        expect(sha1_file($file))->toBe(sha1_file(base_path('tests/fixtures/city-test.mmdb')))->and(glob($file.'.*'))->toBe([]);
        foreach (Http::recorded() as [$request]) {
            expect($request->url())->toStartWith('https://download.db-ip.com/free/dbip-city-lite-');
        }
    } finally {
        @unlink($file);
    }
});

test('a file that belongs to another app is only read, and behind Cloudflare nothing is downloaded by itself', function () {
    Http::fake();
    config(['services.geolite.city_db' => '/srv/linkhop/GeoLite2-City.mmdb', 'app.trusted_proxies' => null]);
    $this->artisan('geolite:update')->assertSuccessful();
    Http::assertNothingSent();
    expect(UpdateGeoLite::wanted())->toBeFalse();
    config(['services.geolite.city_db' => storage_path('app/GeoLite2-City.mmdb')]);
    expect(UpdateGeoLite::wanted())->toBeTrue();
    config(['app.trusted_proxies' => 'cloudflare']);
    expect(UpdateGeoLite::wanted())->toBeFalse();
});
