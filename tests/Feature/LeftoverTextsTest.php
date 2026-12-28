<?php

/*
| Sentences that came from elsewhere (the family manifest, a validation rule) and stayed English in every language.
*/

use App\Models\User;
use Hop\Bio\Models\BioPage;
use Hop\Ui\Assets;

test('a reserved address is refused in the member\'s language', function () {
    $this->actingAs(User::factory()->create())->withCredentials()->withUnencryptedCookie('hop_lang', 'de');

    $this->postJson('/bio/wizard', ['slug' => 'linkhop', 'title' => 'T'])->assertUnprocessable()
        ->assertJsonPath('errors.slug.0', 'Dieser Name ist reserviert.');
});

test('the about page describes the other apps in the visitor\'s language', function () {
    $html = $this->get('/about?lang=id')->assertOk()->getContent();
    expect($html)->toContain('Satu akun untuk semua aplikasi HOP.')->not->toContain('One account for every HOP app.');

    // A new app or a new tagline in the manifest needs its translations here too.
    foreach (Assets::family('biohop') as $app) {
        foreach (glob(lang_path('*.json')) as $file) {
            if (! $app['current']) {
                expect(json_decode(file_get_contents($file), true))->toHaveKey($app['tagline']);
            }
        }
    }
});

test('the profile picture can be taken away again', function () {
    $user = User::factory()->create();
    $page = BioPage::create(['user_id' => $user->id, 'slug' => 'kopi-senja', 'title' => 'Kopi Senja', 'is_published' => true, 'avatar_url' => 'avatars/a.webp']);

    $this->actingAs($user)->get("/bio/{$page->slug}/edit")->assertOk()->assertSee('@click="bioPage.avatar_url = null"', false);
    $this->putJson("/bio/{$page->slug}", ['title' => 'Kopi Senja', 'avatar_url' => null])->assertSuccessful();
    expect($page->fresh()->avatar_url)->toBeNull();
});
