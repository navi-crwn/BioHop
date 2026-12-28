<?php

/*
| The check against bots on the report form and the sign-up forms: on by default, off on purpose with
| TURNSTILE_ENABLED=false, and with a clear message when it is on in production without its keys.
*/

use App\Models\AbuseReport;
use App\Models\User;
use App\Services\TurnstileService;
use Hop\Bio\Models\BioPage;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    $this->withoutVite()->withoutMiddleware(ValidateCsrfToken::class);
    config(['services.turnstile' => ['enabled' => true, 'site_key' => null, 'secret' => null]]);
    $page = BioPage::create(['user_id' => User::factory()->create()->id, 'slug' => 'kopi-senja', 'title' => 'Kopi Senja', 'is_published' => true]);
    $this->form = $page->links()->create(['type' => 'form', 'title' => 'Daftar', 'settings' => ['ask_name' => false, 'ask_email' => true], 'is_active' => true, 'order' => 0]);
    $this->report = ['email' => 'a@example.com', 'reason' => 'This page pretends to be my bank.'];
    $this->entry = ['email' => 'a@example.com', 'consent' => '1'];
});
afterEach(fn () => app()->detectEnvironment(fn () => 'testing'));

test('in production without keys both forms say why nobody can send them', function () {
    app()->detectEnvironment(fn () => 'production');
    foreach (['/report-abuse', '/b/kopi-senja'] as $page) {
        $this->get($page)->assertOk()->assertSee('TURNSTILE_ENABLED=false')->assertDontSee('id="turnstile-script"', false);
    }
    $this->post('/report-abuse', $this->report)->assertSessionHasErrors(['turnstile' => TurnstileService::message()]);
    $this->post('/b/form/'.$this->form->public_id, $this->entry)->assertSessionHasErrorsIn('form_'.$this->form->public_id, ['form' => TurnstileService::message()]);
    expect(AbuseReport::count())->toBe(0)->and($this->form->leads()->count())->toBe(0);
});

test('switched off on purpose, the forms work in production and their limits stay', function () {
    config(['services.turnstile.enabled' => false, 'services.turnstile.site_key' => 'left-over']);
    app()->detectEnvironment(fn () => 'production');
    foreach (['/report-abuse', '/b/kopi-senja'] as $page) {
        $this->get($page)->assertOk()->assertDontSee('TURNSTILE_ENABLED')->assertDontSee('id="turnstile-script"', false)->assertDontSee('left-over');
    }
    $this->post('/b/form/'.$this->form->public_id, $this->entry)->assertSessionHas('form_sent');
    foreach (range(1, 3) as $i) {
        $this->post('/report-abuse', $this->report)->assertSessionHas('status');
    }
    $this->post('/report-abuse', $this->report)->assertSessionHasErrors('reason');
});

test('a list where the token belongs is refused, not an error page', function () {
    config(['services.turnstile.site_key' => 'key', 'services.turnstile.secret' => 'secret']);
    Http::fake();
    $this->post('/report-abuse', $this->report + ['cf-turnstile-response' => ['x']])->assertRedirect()->assertSessionHasErrors('turnstile');
    $this->post('/b/form/'.$this->form->public_id, $this->entry + ['cf-turnstile-response' => ['x']])->assertRedirect()->assertSessionHasErrorsIn('form_'.$this->form->public_id, 'form');
    Http::assertNothingSent();
});
