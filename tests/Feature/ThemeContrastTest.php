<?php

/*
| Every theme has to be readable: text 4.5 : 1 (3 : 1 for the large name) on every part of its background, on its
| buttons and in the boxes that hold the page's own text. Themes with a 'halo' carry their letters on that shadow.
*/

use App\Models\User;
use Hop\Bio\Http\Controllers\BioPageController;
use Hop\Bio\Models\BioPage;
use Hop\Bio\Support\BioThemes;

function tcColour(string $c): array
{
    if ($c[0] === '#') {
        return [...array_map('hexdec', str_split(substr($c, 1), 2)), 1.0];
    }
    preg_match_all('/[\d.]+/', $c, $m);

    return [(float) $m[0][0], (float) $m[0][1], (float) $m[0][2], (float) ($m[0][3] ?? 1)];
}

function tcOver(array $top, array $under): array
{
    return [...array_map(fn ($i) => $top[$i] * $top[3] + $under[$i] * (1 - $top[3]), [0, 1, 2]), 1.0];
}

function tcRatio(array $a, array $b): float
{
    $l = fn ($c) => array_sum(array_map(fn ($v, $w) => $w * (($v /= 255) <= .04045 ? $v / 12.92 : (($v + .055) / 1.055) ** 2.4), array_slice($c, 0, 3), [.2126, .7152, .0722]));
    [$x, $y] = [$l($a), $l($b)];

    return (max($x, $y) + .05) / (min($x, $y) + .05);
}

/** The lowest contrast of a text colour over the layers, along the whole background. */
function tcWorst(string $text, array $layers, string $background): float
{
    preg_match_all('/#[0-9a-f]{6}/i', $background, $m);
    $stops = array_map('tcColour', $m[0]);
    $grounds = $stops;
    for ($i = 1; $i < count($stops); $i++) {
        for ($k = 1; $k < 20; $k++) {
            $grounds[] = array_map(fn ($a, $b) => $a + ($b - $a) * $k / 20, $stops[$i - 1], $stops[$i]);
        }
    }

    return min(array_map(function ($ground) use ($text, $layers) {
        foreach ($layers as $layer) {
            $ground = tcOver(tcColour($layer), $ground);
        }

        return tcRatio(tcOver(tcColour($text), $ground), $ground);
    }, $grounds));
}

dataset('themes', fn () => array_keys((require __DIR__.'/../../packages/bio/config/bio-themes.php')['starters'] + (require __DIR__.'/../../packages/bio/config/bio-themes.php')['presets']));

test('every theme can be read', function (string $id) {
    $t = (config('bio-themes.starters') + config('bio-themes.presets'))[$id];
    $bg = $t['background'];
    $halo = isset($t['halo']) ? [$t['halo']] : [];
    $dark = in_array($id, ['dark', 'minimal-dark', 'galaxy', 'neon', 'cyberpunk', 'aurora', 'midnight', 'matrix'], true);
    $box = BioThemes::boxes($t['text'], $dark, $halo ? $t['link_bg'] : null);

    expect(tcWorst($t['text'], [], $bg))->toBeGreaterThanOrEqual($halo ? 2.4 : 4.5) // the name; with a halo the next line counts
        ->and(tcWorst($t['text'], $halo, $bg))->toBeGreaterThanOrEqual(4.5)
        ->and(tcWorst($t['bio'], $halo, $bg))->toBeGreaterThanOrEqual(4.5)
        ->and(tcWorst($t['link_text'], [$t['link_bg']], $bg))->toBeGreaterThanOrEqual(4.5)
        ->and(tcWorst($t['text'], [$box['bg']], $bg))->toBeGreaterThanOrEqual(4.5)
        ->and(tcWorst($t['text'], [$box['soft']], $bg))->toBeGreaterThanOrEqual(4.5)
        ->and(tcWorst($t['text'], [$box['soft'], $box['item'], $box['open']], $bg))->toBeGreaterThanOrEqual(4.5);
})->with('themes');

test('the wizard\'s colours can be read', function () {
    foreach (BioPageController::WIZARD_PALETTES as [$wallpaper, $button, $letters]) {
        expect(tcRatio(tcColour($button), tcColour($wallpaper)))->toBeGreaterThanOrEqual(4.5)
            ->and(tcRatio(tcColour($letters), tcColour($button)))->toBeGreaterThanOrEqual(4.5);
    }
    $plain = BioThemes::plain();
    expect(tcWorst($plain['text'], [], $plain['background']))->toBeGreaterThanOrEqual(4.5);
});

test('boxes follow the brightness of the letters, also with colours a person chose', function () {
    expect(BioThemes::boxes('#ffffff', false)['bg'])->toBe('rgba(15, 23, 42, 0.45)')
        ->and(BioThemes::boxes('#1e293b', false)['bg'])->toBe('rgba(255, 255, 255, 0.7)');

    $page = BioPage::create(['user_id' => User::factory()->create()->id, 'slug' => 'malam-hari', 'title' => 'Malam', 'is_published' => true, 'theme' => 'none', 'background_type' => 'color', 'background_value' => '#1f2937', 'title_color' => '#ffffff', 'footer_note' => 'Sampai jumpa']);
    $page->links()->create(['type' => 'text', 'title' => 'A', 'content' => 'Halo', 'is_active' => true, 'order' => 0]);
    $html = $this->get('/b/malam-hari')->assertOk()->getContent();

    expect($html)->toContain('background: rgba(15, 23, 42, 0.45)')
        // The line at the bottom is not made paler than the text colour of the page.
        ->not->toMatch('/bio-footer-note[^>]*opacity/')
        ->not->toMatch('/\.powered-link \{[^}]*opacity/');
});

test('the countdown keeps its ground on a translucent button colour', function () {
    expect(BioThemes::countdown('rgba(10, 58, 52, 0.55)', '#ffffff'))->toBe('linear-gradient(135deg, rgba(10, 58, 52, 0.55), color-mix(in srgb, rgba(10, 58, 52, 0.55) 88%, black))');
});

test('the editor preview draws the boxes by the same rule', function () {
    $js = file_get_contents(base_path('packages/bio/resources/views/editor/preview.blade.php'));

    foreach ([BioThemes::boxes('#000000', false), BioThemes::boxes('#ffffff', false), BioThemes::boxes('#ffffff', true)] as $box) {
        foreach ($box as $colour) {
            expect($js)->toContain("'$colour'");
        }
    }
    // A text block takes the page's text colour, as on the public page.
    expect($js)->toContain('color: getEffectiveTitleColor(),')->not->toContain('color: isDarkTheme() ?');
});
