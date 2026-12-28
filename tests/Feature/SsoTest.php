<?php

use App\Models\User;
use Hop\Auth\Ticket;
use Hop\Ui\Apps;
use Illuminate\Support\Str;

function ssoTicket(User $user, string $state, array $extra = []): string
{
    $payload = json_encode(array_merge([
        'sub' => (string) $user->id, 'email' => $user->email, 'aud' => 'biohop', 'state' => $state,
        'iat' => time(), 'exp' => time() + 120, 'jti' => uniqid(), 'status' => $user->status,
    ], $extra));
    $body = Ticket::b64($payload);

    return $body.'.'.Ticket::b64(hash_hmac('sha256', $body, config('hop-auth.secret'), true));
}

test('guests are sent to the hub to sign in and come back to the page they asked for', function () {
    $this->get('/bio')->assertRedirect('/auth/sso?next=%2Fbio');
    $this->get('/login')->assertRedirect('/auth/sso');
    $response = $this->get('/auth/sso?next=/bio/create');
    $response->assertRedirect();
    expect($response->headers->get('Location'))
        ->toStartWith('https://hub.test/sso/biohop?state=')
        ->toContain('return_to='.rawurlencode('http://localhost/auth/sso/callback'));
    $this->get('/register')->assertRedirect('https://hub.test/register');
});

test('a hub ticket signs the shared user in here', function () {
    $user = User::factory()->create();
    $this->withSession(['hop_sso' => ['state' => 'abc', 'next' => '/bio']])
        ->get('/auth/sso/callback?ticket='.ssoTicket($user, 'abc'))
        ->assertRedirect('/bio');
    $this->assertAuthenticatedAs($user);
    $this->get('/bio')->assertOk();
});

test('a ticket for a suspended account or with the wrong state is refused', function () {
    $user = User::factory()->suspended()->create();
    $this->withSession(['hop_sso' => ['state' => 'abc', 'next' => '/bio']])
        ->get('/auth/sso/callback?ticket='.ssoTicket($user, 'abc'))
        ->assertForbidden();
    $this->assertGuest();
    $active = User::factory()->create();
    $this->withSession(['hop_sso' => ['state' => 'abc', 'next' => '/bio']])
        ->get('/auth/sso/callback?ticket='.ssoTicket($active, 'other'))
        ->assertForbidden();
});

test('signing out ends the session here and continues at the hub', function () {
    $user = User::factory()->create();
    $this->actingAs($user)->post('/logout')->assertRedirect('https://hub.test/logout?return='.urlencode(route('home')));
    $this->assertGuest();
});

test('a suspended member is signed out on the next request', function () {
    $user = User::factory()->create();
    $this->actingAs($user)->get('/bio')->assertOk();
    $user->forceFill(['status' => User::STATUS_SUSPENDED])->save();
    $this->actingAs($user->fresh())->get('/bio')->assertRedirect(rtrim(config('hop.hub_url'), '/').'/suspended');
});

test('there is no local registration or password login', function () {
    $this->post('/login', ['email' => 'a@b.c', 'password' => 'x'])->assertStatus(405);
    $this->post('/register', [])->assertStatus(405);
});

it('lets the logout chain leave for every HOP host (form-action covers the redirects)', function () {
    config([
        'hop-auth.hub_url' => 'https://hub.hel.ink',
        'hop.public_url' => 'https://hel.ink',
        'hop.apps.linkhop.url' => 'https://link.hel.ink',
        'hop.apps.biohop.url' => 'https://bio.hel.ink',
        'hop.apps.pixelhop.url' => 'https://p.hel.ink',
    ]);
    $csp = $this->get('/up')->headers->get('Content-Security-Policy') ?? $this->get('/auth/sso')->headers->get('Content-Security-Policy');
    preg_match('/form-action ([^;]+)/', (string) $csp, $m);
    foreach (['https://hel.ink', 'https://link.hel.ink', 'https://bio.hel.ink', 'https://p.hel.ink'] as $origin) {
        expect($m[1] ?? '')->toContain($origin);
    }
    // NoteHop is a step of the chain too but is not in hop.apps: the family's subdomains cover it.
    expect($m[1] ?? '')->toContain('https://*.hel.ink');
});

test('sign-out asks the hub to bring the person back to this app, not to the hub home', function () {
    $user = User::factory()->create();

    $location = $this->actingAs($user)->post('/logout')->headers->get('Location');
    parse_str((string) parse_url($location, PHP_URL_QUERY), $query);
    expect($location)->toStartWith('https://hub.test/logout?')
        ->and($query['return'])->toBe(route('home'));
});

test('the footer opens with the family row and has no language row', function () {
    $page = $this->get('/about')->assertOk()->getContent();
    preg_match('~<footer.*</footer>~s', $page, $m);
    // The language button is in the header, so what must be missing below is really what the page calls it.
    expect(Str::before($page, '<footer'))->toContain('aria-label="Language: EN"')->toContain('?lang=');
    expect($m[0])->toContain('<b>HEL.ink</b>')->toContain('Part of')->toContain('href="'.Apps::siteUrl().'"')
        ->not->toContain('aria-label="Language')->not->toContain('?lang=');
});
