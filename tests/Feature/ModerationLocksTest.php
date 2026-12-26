<?php

use App\Models\AbuseFlag;
use App\Models\User;
use Hop\Bio\Models\BioPage;

test('a page disabled by moderation cannot be copied into a new, unlocked page', function () {
    $user = User::factory()->create();
    $page = indexablePage($user, 'locked', ['is_published' => false]);
    AbuseFlag::create(['subject_type' => 'bio_page', 'subject_id' => $page->id, 'user_id' => $user->id, 'score' => 80, 'signals' => [], 'action' => 'disabled', 'status' => 'open', 'summary' => 'Moderated']);

    $this->actingAs($user)->post('/bio/locked/duplicate')->assertForbidden();
    expect(BioPage::where('slug', 'lockedcopy')->exists())->toBeFalse();
});

test('a member cannot give a page the Verified badge, an admin can, and a page that has it keeps it', function () {
    $user = User::factory()->create();
    BioPage::create(['user_id' => $user->id, 'slug' => 'badgeme', 'title' => 'B', 'is_published' => true]);
    $this->actingAs($user)->putJson('/bio/badgeme', ['badge' => 'verified'])->assertStatus(422);
    $this->putJson('/bio/badgeme', ['badge' => 'star'])->assertOk();

    $admin = User::factory()->admin()->create();
    BioPage::create(['user_id' => $admin->id, 'slug' => 'official', 'title' => 'O', 'is_published' => true]);
    $this->actingAs($admin)->putJson('/bio/official', ['badge' => 'verified'])->assertOk();

    $kept = BioPage::create(['user_id' => $user->id, 'slug' => 'kept', 'title' => 'K', 'is_published' => true, 'badge' => 'verified']);
    $this->actingAs($user)->putJson('/bio/kept', ['badge' => 'verified'])->assertOk();
    expect($kept->fresh()->badge)->toBe('verified');
});
