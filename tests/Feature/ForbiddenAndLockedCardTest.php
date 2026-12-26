<?php

use App\Models\AbuseFlag;
use App\Models\User;
use Hop\Bio\Models\BioPage;

/*
| LH2-01 (BioHop): "No access" is a real page with a way back, not the bare "403 | FORBIDDEN" screen; and a page that a
| moderator switched off has no Duplicate button and says so on its card.
*/

function lockedPage(User $user): BioPage
{
    $page = BioPage::create(['user_id' => $user->id, 'slug' => 'lockedpage', 'title' => 'Locked', 'is_published' => false]);
    AbuseFlag::create(['subject_type' => 'bio_page', 'subject_id' => $page->id, 'action' => AbuseFlag::ACTION_DISABLED, 'status' => 'open', 'score' => 90, 'signals' => []]);

    return $page;
}

test('another member\'s editor answers the "No access" page with a way back to my pages', function () {
    $page = BioPage::create(['user_id' => User::factory()->create()->id, 'slug' => 'notmine', 'title' => 'Not mine']);

    $html = $this->actingAs(User::factory()->create())->get('/bio/notmine/edit')->assertForbidden()->getContent();
    expect($html)->toContain('<title>No access - BioHop</title>')->toContain('>No access</h1>')
        ->toContain('href="'.route('bio.index').'"')->not->toContain('FORBIDDEN')->not->toContain('This action is unauthorized');
});

test('the moderation reason is shown on the page, translated', function () {
    $user = User::factory()->create();
    lockedPage($user);

    $html = $this->actingAs($user)->withUnencryptedCookie('hop_lang', 'id')->post('/bio/lockedpage/duplicate')->assertForbidden()->getContent();
    expect($html)->toContain('Tidak ada akses')->toContain('Halaman ini dinonaktifkan oleh moderator, jadi tidak bisa disalin.');
});

test('a locked page card has no Duplicate button and says a moderator disabled it', function () {
    $user = User::factory()->create();
    $locked = lockedPage($user);
    $open = BioPage::create(['user_id' => $user->id, 'slug' => 'openpage', 'title' => 'Open', 'is_published' => false]);

    $html = $this->actingAs($user)->get('/bio')->assertOk()->getContent();
    expect($html)->not->toContain('action="'.route('bio.duplicate', $locked).'"')
        ->toContain('action="'.route('bio.duplicate', $open).'"')
        ->toContain('Disabled by a moderator')
        ->and(substr_count($html, 'data-locked-chip'))->toBe(1);
});
