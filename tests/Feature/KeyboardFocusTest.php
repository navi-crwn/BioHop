<?php

/*
| The frame around the element that has the keyboard: one solid colour per theme, 3:1 or more on every background of that
| theme, and nowhere an "outline: none" that leaves an element without a frame. Pages have one main landmark.
*/

use App\Models\User;
use Hop\Bio\Models\BioPage;

function focusLuminance(array $rgb): float
{
    [$r, $g, $b] = array_map(fn ($c) => ($c /= 255) <= 0.03928 ? $c / 12.92 : (($c + 0.055) / 1.055) ** 2.4, $rgb);

    return 0.2126 * $r + 0.7152 * $g + 0.0722 * $b;
}

test('the focus colour of every theme stands out from its backgrounds', function () {
    $focus = file_get_contents(resource_path('css/focus.css'));
    $backgrounds = [
        ':root {' => ['#ffffff', '#f1f5f9', '#f8fafc', '#e6e8fd'],
        ':root.dark {' => ['#080b18', '#161b30', '#1e293b', '#334155'],
        ':root[data-palette="mist"] {' => ['#ffffff', '#f4f6fc', '#eef1fa'],
        ':root[data-palette="sand"] {' => ['#ffffff', '#faf6f1', '#f5eee6'],
        ':root.dark[data-palette="mist"] {' => ['#0d1120', '#141a2e', '#1a2138'],
        ':root.dark[data-palette="sand"] {' => ['#17110d', '#1f1814', '#271f19'],
    ];
    foreach ($backgrounds as $selector => $colours) {
        expect(preg_match('/^'.preg_quote($selector, '/').' --hop-focus: #([0-9a-f]{6}); }$/m', $focus, $m))->toBe(1, $selector);
        foreach ($colours as $colour) {
            $a = focusLuminance(sscanf($m[1], '%2x%2x%2x'));
            $b = focusLuminance(sscanf($colour, '#%2x%2x%2x'));
            expect((max($a, $b) + 0.05) / (min($a, $b) + 0.05))->toBeGreaterThanOrEqual(3.0, "$selector on $colour");
        }
    }
});

test('no style takes the frame away without drawing another', function () {
    $allowed = [
        'focus.css' => 2,        // the field in a box and the 3D picture: the box and the figure show it
        'profile-hero.css' => 1, // the claim field: its box shows it
    ];
    foreach (glob(resource_path('css/*.css')) as $file) {
        $found = preg_match_all('/[^{}]*:focus[^{}]*\{[^}]*outline: ?(?:none|0)\b/', file_get_contents($file));
        expect($found)->toBe($allowed[basename($file)] ?? 0, basename($file));
    }
    $views = [...glob(resource_path('views/**/*.blade.php')), ...glob(base_path('packages/bio/resources/views/*.blade.php')), ...glob(base_path('packages/bio/resources/views/*/*.blade.php'))];
    foreach ($views as $file) {
        expect(file_get_contents($file))->not->toMatch('/focus(?:-visible)?:(?:outline-(?:none|hidden)|ring)|outline: none/', basename($file));
    }
    // A public page can have any background: a white line between two dark ones.
    expect(file_get_contents(resource_path('css/public.css')))->toContain(':focus-visible:focus-visible { outline: 2px solid #fff; outline-offset: 2px; box-shadow: 0 0 0 6px #0f172a; }');
});

test('every page has one main landmark', function (string $path, array $page = []) {
    $user = User::factory()->create();
    BioPage::create($page + ['user_id' => $user->id, 'slug' => 'kopi-senja', 'title' => 'Kopi Senja', 'is_published' => true]);
    if (str_starts_with($path, '/bio')) {
        $this->actingAs($user);
    }
    $html = $this->withoutVite()->get($path)->getContent();

    expect(preg_match_all('/<main\b/', $html))->toBe(1)->and(substr_count($html, '</main>'))->toBe(1);
})->with([
    'public page' => ['/b/kopi-senja'],
    'password' => ['/b/kopi-senja', ['password_enabled' => true, 'password' => 'hash']],
    'age' => ['/b/kopi-senja', ['content_warning' => 'adult']],
    'no such page' => ['/b/tidak-ada'],
    'no such address' => ['/tidak/ada'],
    'home' => ['/'],
    'report' => ['/report-abuse'],
    'editor' => ['/bio/kopi-senja/edit'],
    'preview' => ['/bio/kopi-senja/preview'],
    'my pages' => ['/bio'],
]);

test('the share dialog on a page is a dialog with a name', function () {
    BioPage::create(['user_id' => User::factory()->create()->id, 'slug' => 'kopi-senja', 'title' => 'Kopi Senja', 'is_published' => true]);
    $this->get('/b/kopi-senja')->assertSee('id="share-modal" role="dialog" aria-modal="true" aria-labelledby="share-title"', false)->assertSee('id="share-title"', false)
        ->assertSee('mailto:?subject=Kopi%20Senja&body=', false);
});
