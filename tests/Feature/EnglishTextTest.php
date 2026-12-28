<?php

use Hop\Bio\Models\BioLink;
use Hop\Bio\Support\Brands;
use Hop\Bio\Support\ScriptWords;
use Hop\Bio\Support\Webhooks;
use Tests\Support\EnglishText;

/*
| What a member or a visitor can read, in nine languages. A new sentence in a template goes into __('…'), one in an Alpine
| expression into $tr('…'), one in a script into tr('…'). Then run php scripts/script-words.php and add the sentence to
| every lang/*.json. A name or a piece of code that must stay as it is goes on the list below.
*/

/** Text that is the same in every language: file ending => list. */
const SAME_EVERYWHERE = [
    'show.blade.php' => ['{{ $bioPage->seo_title ?? $bioPage->title }} | BioHop', 'LinkedIn', 'animation-delay:', 'bold'],
    'partials/trackers.blade.php' => ['PageView'],
    'not-found.blade.php' => ["{{ __('Page not found') }} - BioHop"],
    'import.blade.php' => ['linktr.ee/yourname'],
    'editor/settings-tab.blade.php' => ['G-XXXXXXXXXX', 'CXXXXXXXXXXXXXXXXXX', 'GTM-XXXXXXX'],
    'editor/index.blade.php' => ['console.log(1)', 'JavaScript', 'Python', 'PHP', 'Bash', 'JSON', 'John Doe', '<div>…</div>', 'Enter', 'Esc'],
    'editor/preview.blade.php' => [') center/cover fixed', 'nofollow noreferrer noopener', 'bold'],
    'editor/appearance-tab.blade.php' => ['XL'],
    'js/safe-html.js' => ['nofollow noreferrer noopener'],
    // answers to a machine, and reasons that are stored in English and translated when they are shown (errorText)
    'Support/ProductMeta.php' => ['Not a web page'],
    'Support/Webhooks.php' => ['Address not allowed', 'The receiver answered', 'Could not connect'],
    'Support/SafeFetch.php' => ['Address not allowed', 'Not readable', 'Too many redirects'],
    'Support/FeedReader.php' => ['Not a feed'],
    'Support/PixelHopMedia.php' => ['This member has no PixelHop account yet.'],
    'Support/NoteHopNotes.php' => ['This member has not signed in to NoteHop yet.'],
    'Controllers/BioWebhookController.php' => ['A test from BioHop.'],
    'Models/BioLink.php' => ['Contact card'], // TYPE_NAMES, translated in typeName()
];

/** @return array<string, string> */
function catalogue(string $code): array
{
    return json_decode(file_get_contents(lang_path($code.'.json')), true);
}

function englishTextIn(string $file, string $source): array
{
    return match (true) {
        str_ends_with($file, '.blade.php') => EnglishText::inBlade($source),
        str_ends_with($file, '.js') => EnglishText::inScript($source),
        default => EnglishText::inPhp($source),
    };
}

test('no page, dialog, message or script of the editor speaks only English', function () {
    $files = [
        ...EnglishText::files(base_path(), ['packages/bio/resources/views'], '.blade.php'),
        ...EnglishText::files(base_path(), ['packages/bio/src', 'app/Bio', 'app/Http/Middleware'], '.php'),
        ...glob(base_path('resources/js/*.js')),
        resource_path('views/components/turnstile.blade.php'),
    ];
    // the hub's signed API answers a program; the home page's own script shows no text; the font names stay names
    $skip = '~VerifyHubRequest|AdminMiddleware|/home\.js$~';
    $fonts = '~^(Inter|Poppins|Roboto|Montserrat|Nunito|Open Sans|Lato|Raleway|Quicksand|DM Sans|Manrope|Plus Jakarta Sans|Lexend|Space Grotesk|Work Sans|Oswald|Playfair Display|Merriweather)$|serif$~';
    expect(count($files))->toBeGreaterThan(60);
    $found = [];
    foreach ($files as $file) {
        if (preg_match($skip, $file)) {
            continue;
        }
        $same = [];
        foreach (SAME_EVERYWHERE as $ending => $texts) {
            $same = [...$same, ...(str_ends_with($file, '/'.$ending) ? $texts : [])];
        }
        foreach (englishTextIn($file, file_get_contents($file)) as $hit) {
            $text = trim($hit['text']);
            if (! in_array($text, $same, true) && ! (str_ends_with($file, 'editor.js') && preg_match($fonts, $text))) {
                $found[] = str_replace(base_path().'/', '', $file).':'.$hit['line'].' '.$text;
            }
        }
    }
    expect($found)->toBe([]);
});

test('the check sees English text where a person would put it', function (string $file, string $source, string $text) {
    expect(array_map(fn ($hit) => trim($hit['text']), englishTextIn($file, $source)))->toBe($text === '' ? [] : [$text]);
})->with([
    ['a.blade.php', '<p class="x">Privacy mode</p>', 'Privacy mode'],
    ['a.blade.php', '<input placeholder="Search blocks">', 'Search blocks'],
    ['a.blade.php', '<span x-text="open ? \'Hide password\' : $tr(\'Show password\')"></span>', 'Hide password'],
    ['a.blade.php', "<p>{{ __('Privacy mode') }}</p>", ''],
    ['a.js', "this.showNotification('Not saved yet', 'error');", 'Not saved yet'],
    ['a.js', "this.showNotification(tr('Not saved yet'), 'error');", ''],
    ['a.php', "<?php return response()->json(['message' => 'The page is gone.'], 404);", 'The page is gone.'],
    ['a.php', "<?php return response()->json(['message' => __('The page is gone.')], 404);", ''],
]);

test('the list of sentences the scripts show is current', function () {
    expect(require base_path('packages/bio/resources/script-words.php'))->toBe(EnglishText::allScriptKeys(base_path()));
});

test('every sentence in the code has a translation in every language, with the same placeholders', function () {
    $used = [...array_keys(EnglishText::allTranslationKeys(base_path())), ...ScriptWords::keys(), ...array_values(BioLink::TYPE_NAMES),
        'This link type is not allowed.', 'This destination is not allowed due to our security policy.'];
    // file texts such as validation.in are in lang/<language>/*.php
    $used = array_unique(array_filter($used, fn ($key) => ! preg_match('/^[a-z_-]+\.[a-z_.]+$/', $key)));
    expect(count($used))->toBeGreaterThan(900);
    $faults = [];
    foreach (glob(lang_path('*.json')) as $path) {
        $code = basename($path, '.json');
        $texts = catalogue($code);
        foreach ($used as $key) {
            if (blank($texts[$key] ?? null)) {
                $faults[] = "{$code}: \"{$key}\" is missing";

                continue;
            }
            preg_match_all('/:[a-z]+/', $key, $want);
            preg_match_all('/:[a-z]+/', $texts[$key], $has);
            if (array_diff(array_unique($has[0]), $want[0]) || (! str_contains($key, '|') && array_diff($want[0], $has[0]))) {
                $faults[] = "{$code}: \"{$key}\" has other placeholders";
            }
        }
    }
    expect($faults)->toBe([]);
});

test('a script gets its sentences in the language of the page', function () {
    app()->setLocale('id');
    $words = ScriptWords::translated();
    expect($words['Unsaved changes'])->toBe(catalogue('id')['Unsaved changes'])->not->toBe('Unsaved changes');
    foreach (['editor/index', 'editor/preview', 'create'] as $view) {
        expect(file_get_contents(base_path("packages/bio/resources/views/{$view}.blade.php")))->toContain("@include('bio::partials.script-words')");
    }
    expect(view('bio::partials.script-words')->render())->toContain('id="script-words"');
    app()->setLocale('en');
    expect(trim(view('bio::partials.script-words')->render()))->toBe('');
});

test('ordinary words among the platforms are translated, brands keep their name', function () {
    app()->setLocale('ja');
    $platforms = Brands::platforms();
    expect($platforms['website']['name'])->toBe(catalogue('ja')['Website'])->not->toBe('Website')
        ->and($platforms['medium']['name'])->toBe('Medium')->and($platforms['shop']['name'])->toBe('Shop')
        ->and(array_keys($platforms))->toBe(array_keys(config('brands.platforms')));
});

test('the reason a webhook delivery failed is read in the language of the page', function () {
    app()->setLocale('de');
    $de = catalogue('de');
    expect(Webhooks::errorText('The receiver answered 500'))->toBe(str_replace(':code', '500', $de['The receiver answered :code']))
        ->and(Webhooks::errorText('Could not connect'))->toBe($de['Could not connect'])->not->toBe('Could not connect')
        ->and(Webhooks::errorText('Address not allowed'))->toBe($de['Address not allowed'])
        ->and(Webhooks::errorText('cURL error 60'))->toBe('cURL error 60')
        ->and(Webhooks::errorText(null))->toBeNull();
});

test('the dark mode command does not look for a button by its English name', function () {
    $js = file_get_contents(resource_path('js/editor.js'));
    expect($js)->toContain('window.toggleTheme?.()')->not->toContain('aria-label="Toggle dark mode"')->not->toContain('aria-label*=');
});

test('the Indonesian texts say "file", as the other HOP apps do', function () {
    foreach ([lang_path('id.json'), ...glob(lang_path('id/*.php')), app_path('Http/Controllers/Api/HopBioController.php'), app_path('Console/Commands/SweepUploads.php')] as $path) {
        expect(preg_match('/berkas/i', file_get_contents($path)))->toBe(0, $path);
    }
});
