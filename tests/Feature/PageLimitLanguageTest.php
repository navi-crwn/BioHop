<?php

use App\Models\User;
use App\Support\BioLimits;
use Hop\Bio\Models\BioPage;

/*
| The "too many pages" message and the Delete button on My pages are in the member's language.
*/

test('the page limit message is translated', function () {
    BioLimits::save(['bio.max_pages_per_user' => 1]);
    $user = User::factory()->create();
    $page = BioPage::create(['user_id' => $user->id, 'slug' => 'limitid', 'title' => 'Limit']);
    $this->actingAs($user);

    $this->postJson(route('bio.wizard').'?lang=id', ['slug' => 'second1', 'title' => 'Dua'])
        ->assertStatus(422)->assertJsonPath('message', 'Kamu sudah mencapai batas 1 halaman bio.');
    $this->from('/bio')->post(route('bio.duplicate', $page).'?lang=id')->assertSessionHasErrors(['slug' => 'Kamu sudah mencapai batas 1 halaman bio.']);
});

test('the delete button on My pages is translated', function () {
    $view = file_get_contents(base_path('packages/bio/resources/views/index.blade.php'));

    expect($view)->not->toContain('title="Delete" aria-label="Delete {{ $bioPage->title }}"')
        ->toContain("aria-label=\"{{ __('Delete :title', ['title' => \$bioPage->title]) }}\"");
});
