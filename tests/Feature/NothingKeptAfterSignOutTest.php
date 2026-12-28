<?php

/* After a sign-out the Back button must not show the account again: nothing made for a signed-in person may be kept by the browser. */

use App\Http\Middleware\NoStoreWhenSignedIn;
use App\Models\User;
use Hop\Bio\Models\BioLink;
use Hop\Bio\Models\BioPage;
use Illuminate\Support\Facades\Route;

test('no page, answer or download for a signed-in person may be kept by the browser', function () {
    $user = User::factory()->create(['email_verified_at' => now()]);
    $page = BioPage::create(['user_id' => $user->id, 'slug' => 'kept-page', 'title' => 'Kept', 'is_published' => true]);
    $form = BioLink::create(['bio_page_id' => $page->id, 'type' => 'form', 'title' => 'Join', 'order' => 0, 'is_active' => true]);
    $values = ['bioPage' => 'kept-page', 'slug' => 'kept-page', 'bioLink' => $form->id];
    $checked = $kept = [];
    foreach (Route::getRoutes() as $route) {
        // The rest is the same file for everybody (icons, pictures, robots.txt: they have no session, see NoCookieOnFilesTest)
        // or not for a browser (the hub's and Imperium's own calls).
        if (! in_array('GET', $route->methods()) || ! in_array('web', $route->gatherMiddleware()) || str_contains($route->uri(), 'logout')
            || in_array(NoStoreWhenSignedIn::class, $route->excludedMiddleware()) || $route->getName() === 'bio.public.qr') {
            continue;
        }
        $path = '/'.preg_replace_callback('/\{(\w+)\??\}/', fn ($m) => (string) ($values[$m[1]] ?? 'x'), ltrim($route->uri(), '/'));
        $response = $this->actingAs($user)->get($path);
        if ($response->getStatusCode() !== 200 || $response->headers->hasCacheControlDirective('public')) {
            continue;
        }
        $checked[] = $path;
        if (! $response->headers->hasCacheControlDirective('no-store')) {
            $kept[] = $path;
        }
    }
    expect($kept)->toBe([])->and($checked)->toContain('/', '/bio', '/bio/kept-page/edit', '/bio/kept-page/analytics', '/bio/kept-page/links/'.$form->id.'/leads.csv', '/settings', '/settings/export');
});

test('pages for guests say so, and the wizard keeps its answers for one person', function () {
    foreach (['/', '/help', '/changelog'] as $path) {
        $this->get($path)->assertSee(' data-guest', false);
    }
    $user = User::factory()->create(['email_verified_at' => now()]);
    $this->actingAs($user);
    foreach (['/', '/help', '/changelog'] as $path) {
        $this->get($path)->assertDontSee(' data-guest', false);
    }
    $this->get('/bio/create')->assertSee('"who":"'.$user->id.'"', false)->assertSee('s.who !== C.who', false);
});
