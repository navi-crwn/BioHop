<?php

use App\Models\User;
use Hop\Bio\Models\BioPage;

test('each page card opens the page straight away: Visit when live, Preview for a draft, and copies its link', function () {
    $user = User::factory()->create();
    $live = BioPage::create(['user_id' => $user->id, 'slug' => 'livepage', 'title' => 'Live', 'is_published' => true]);
    $draft = BioPage::create(['user_id' => $user->id, 'slug' => 'draftpage', 'title' => 'Draft', 'is_published' => false]);

    $html = $this->actingAs($user)->get(route('bio.index'))->assertOk()->getContent();

    expect($html)->toContain('href="'.public_url('b/livepage').'" target="_blank"')
        ->toContain('href="'.route('bio.preview', $draft).'" target="_blank"')
        ->toContain('data-copy-text="'.public_url('b/livepage').'"')
        ->toContain('data-copy-text="'.public_url('b/draftpage').'"');
});
