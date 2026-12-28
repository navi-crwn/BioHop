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
