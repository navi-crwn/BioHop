<?php

/* A number and its word agree in every language. Laravel's rules do not know "pt-BR" and would always take the first form. */

const PLURAL_LANGUAGES = ['en', 'id', 'de', 'es', 'fr', 'ja', 'pt-BR', 'ru', 'zh-CN'];

/** Every text the program gives to trans_choice(). */
function pluralKeys(): array
{
    $keys = [];
    foreach ([app_path(), resource_path('views'), base_path('packages/bio/src'), base_path('packages/bio/resources/views')] as $dir) {
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS)) as $file) {
            preg_match_all("/trans_choice\('((?:[^'\\\\]|\\\\.)+)'/", file_get_contents($file), $m);
            array_push($keys, ...array_map('stripslashes', $m[1]));
        }
    }

    return array_values(array_unique($keys));
}

test('0, 1 and 2 take the right form', function (string $lang) {
    app()->setLocale($lang);
    $votes = array_map(fn ($n) => trans_choice(':count vote|:count votes', $n, ['count' => $n]), [0, 1, 2, 5]);
    expect($votes)->toBe([
        'en' => ['0 votes', '1 vote', '2 votes', '5 votes'],
        'id' => ['0 suara', '1 suara', '2 suara', '5 suara'],
        'de' => ['0 Stimmen', '1 Stimme', '2 Stimmen', '5 Stimmen'],
        'es' => ['0 votos', '1 voto', '2 votos', '5 votos'],
        'fr' => ['0 vote', '1 vote', '2 votes', '5 votes'],
        'ja' => ['0 票', '1 票', '2 票', '5 票'],
        'pt-BR' => ['0 votos', '1 voto', '2 votos', '5 votos'],
        'ru' => ['0 голосов', '1 голос', '2 голоса', '5 голосов'],
        'zh-CN' => ['0 票', '1 票', '2 票', '5 票'],
    ][$lang]);
})->with(PLURAL_LANGUAGES);

test('every text with a number has the forms its language needs', function (string $lang) {
    app()->setLocale($lang);
    $texts = json_decode(file_get_contents(lang_path($lang.'.json')), true);
    $keys = pluralKeys();
    expect(count($keys))->toBeGreaterThanOrEqual(5);
    foreach ($keys as $key) {
        expect($texts)->toHaveKey($key);
        [$none, $one, $two] = array_map(fn ($n) => trans_choice($key, $n, ['count' => '#', 'max' => 9]), [0, 1, 2]);
        foreach ([$none, $one, $two] as $text) {
            expect($text)->toContain('#')->not->toContain('|')->not->toContain('{1}')->not->toContain('[0');
        }
        if (in_array($lang, ['en', 'de', 'es', 'fr', 'pt-BR'], true)) {
            expect($two)->not->toBe($one, "$lang: $key");
        }
    }
})->with(PLURAL_LANGUAGES);
