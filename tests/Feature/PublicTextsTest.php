<?php

use Hop\Bio\Support\BioThemes;
use Hop\Ui\Locales;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/*
| The public pages say what BioHop does, no more. The numbers come from the code, and a feature nobody can use is not
| promised.
*/

/** @return array<string, string> */
function textsOf(string $code): array
{
    return json_decode(file_get_contents(lang_path($code.'.json')), true);
}

test('the home page and Features give the number of themes the picker has', function () {
    $count = count(BioThemes::picker());
    $home = $this->get('/')->assertOk()->getContent();

    expect($home)->toContain('data-count="'.$count.'">'.$count.'</b>')->toContain("<span>{$count} themes</span>")->not->toContain('20+');
    $this->get('/features')->assertOk()->assertSee($count.' themes such as Galaxy, Neon, Aurora and Midnight')->assertDontSee('20+');
});

test('the gallery on the home page shows only themes a member can pick', function () {
    preg_match_all('/data-theme-key="([^"]+)"/', $this->get('/')->getContent(), $m);

    expect(array_unique($m[1]))->toHaveCount(12)
        ->and(array_diff($m[1], array_keys(BioThemes::picker())))->toBe([]);
});

test('no public page promises custom CSS or code snippets', function (string $code) {
    foreach (['/', '/features', '/help', '/faq', '/about'] as $path) {
        $text = strip_tags(preg_replace('~<(script|style)\b.*?</\1>~s', '', $this->get($path.'?lang='.$code)->assertOk()->getContent()));
        expect($text)->not->toContain('CSS')->not->toMatch('/code snippet|Code-Snippet|cuplikan kode|trechos de código|фрагменты кода|代码片段/iu');
    }
})->with(fn () => Locales::codes());

test('the privacy page says that no location service gets the address of a visitor', function () {
    $this->get('/privacy')->assertOk()
        ->assertSee('No location service receives a visitor\'s IP address.')
        ->assertSee('Google Tag Manager');
});

test('a copy that asks a location service says so on its privacy page', function () {
    config()->set('services.visitor_lookups.ipinfo', true);

    $this->get('/privacy')->assertOk()
        ->assertDontSee('No location service receives')
        ->assertSee('is sent to a location service: ipinfo.io.');
});

test('each language uses one form of address', function () {
    // The privacy and terms pages in Indonesian are formal from the first line to the last.
    $legal = file_get_contents(resource_path('views/pages/privacy.blade.php')).file_get_contents(resource_path('views/pages/terms.blade.php'));
    $legal = str_replace("\\'", "'", $legal);
    foreach (textsOf('id') as $key => $text) {
        $isLegal = str_contains($legal, "'".$key."'") || str_contains($legal, '"'.$key.'"');
        expect($text)->not->toMatch($isLegal ? '/\bkamu\b|\b(halaman|akun|alamat|data|blok)mu\b/i' : '/\bAnda\b/', $key);
    }
    foreach (textsOf('de') as $key => $text) {
        // "Sie" in the middle of a sentence is an address; at its start it can be "they".
        expect($text)->not->toMatch('/\bIhnen\b|\bIhre[mnrs]\b|(?<![.!?:] )(?<!^)\bSie\b/u', $key);
    }
    foreach (textsOf('zh-CN') as $key => $text) {
        expect($text)->not->toContain('您', $key);
    }
    foreach (textsOf('ru') as $key => $text) {
        expect($text)->not->toMatch('/\b(ты|тебя|тебе|тво[йяёюеи]\w*)\b/iu', $key);
    }
    foreach (textsOf('pt-BR') as $key => $text) {
        expect($text)->not->toMatch('/\b(tu|teus?|tuas?|tens|podes|desliza|telemóvel|partilh\w+|contacto|ficheiros?)\b/iu', $key);
    }
});

/** @return array<string, string> README files by language */
function readmes(): array
{
    $files = ['en' => base_path('README.md')];
    foreach (array_diff(Locales::codes(), ['en']) as $code) {
        $files[$code] = base_path("README.{$code}.md");
    }

    return array_map(file_get_contents(...), $files);
}

test('every README lists the scheduled commands and no other', function () {
    preg_match_all("/Schedule::command\('([a-z:-]+)/", file_get_contents(base_path('routes/console.php')), $m);
    $scheduled = array_values(array_unique($m[1]));
    sort($scheduled);
    foreach (readmes() as $code => $text) {
        preg_match_all('/^\| `([a-z]+:[a-z:-]+)/m', $text, $rows);
        $listed = array_values(array_unique($rows[1]));
        sort($listed);
        expect($listed)->toBe($scheduled, $code);
    }
});

test('every README names the same settings and commands as the English one', function () {
    $names = function (string $text): array {
        preg_match_all('/`[^`\n]+`/', $text, $m);
        $names = array_values(array_unique($m[0]));
        sort($names);

        return $names;
    };
    $all = readmes();
    foreach ($all as $code => $text) {
        expect($names($text))->toBe($names($all['en']), $code);
    }
});

test('.env.example has every setting the README names', function () {
    preg_match_all('/`([A-Z][A-Z0-9]*_[A-Z0-9_]*[A-Z0-9])(?:=[^`]*)?`/', readmes()['en'], $m);
    $example = file_get_contents(base_path('.env.example'));
    // HOP_SSO_SECRET_BIOHOP is a line in the hub's .env, not in this one.
    $missing = array_values(array_filter(array_diff(array_unique($m[1]), ['HOP_SSO_SECRET_BIOHOP']), fn ($key) => ! preg_match('/^#? ?'.$key.'=/m', $example)));

    expect($missing)->toBe([]);
});

test('README and documentation pages name the real number of themes and the words of the app', function () {
    $count = (string) count(BioThemes::picker());
    foreach (Locales::codes() as $code) {
        $page = file_get_contents(base_path("docs/{$code}/index.html"));
        expect($page)->toContain($count)->not->toContain('20+')->not->toContain('CSS');
    }
    foreach ([readmes()['id'], file_get_contents(base_path('docs/id/index.html')), file_get_contents(base_path('docs/locales.ini'))] as $text) {
        expect($text)->not->toMatch('/\bberkas\b|\bAnda\b/i');
    }
});

test('the button at the end of Features is white on violet, not violet on violet', function () {
    $css = file_get_contents(resource_path('css/app.css'));

    expect(strpos($css, '.info-prose a.text-white { color: #fff;'))->toBeGreaterThan(strpos($css, '.dark .info-prose a {'));
    $this->get('/features')->assertSee('font-semibold text-white', false);
});
