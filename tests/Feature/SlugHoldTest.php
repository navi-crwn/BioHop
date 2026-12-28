<?php

use App\Http\Controllers\Api\HopBioController;
use App\Models\AbuseFlag;
use App\Models\User;
use App\Support\BioLimits;
use Hop\Bio\Models\BioPage;
use Hop\Bio\Support\SlugHold;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;

/*
| An address that comes free stays closed to other people for 90 days. The same account may take it back at once; after an
| account deletion only the address and the date are left.
*/

beforeEach(function () {
    [$this->ana, $this->budi] = User::factory()->count(2)->create();
    $this->page = BioPage::create(['user_id' => $this->ana->id, 'slug' => 'kopi-senja', 'title' => 'Kopi', 'is_published' => true]);
});

/** What the address check says to this member; null when the address is free for them. */
function askForSlug(User $user, string $slug): ?string
{
    $answer = test()->actingAs($user)->getJson('/bio/check-slug?slug='.$slug)->assertOk();

    return $answer->json('available') ? null : $answer->json('message');
}

test('a deleted page keeps its address for the owner and closes it to others for 90 days', function () {
    $this->actingAs($this->ana)->delete('/bio/kopi-senja')->assertRedirect();
    $until = now()->addDays(90)->isoFormat('LL');
    expect(askForSlug($this->budi, 'kopi-senja'))->toContain('on hold until '.$until)
        ->and(askForSlug($this->ana, 'kopi-senja'))->toBeNull();

    $this->actingAs($this->ana)->post('/bio', ['slug' => 'kopi-senja', 'title' => 'Back again'])->assertSessionHasNoErrors();
    expect(BioPage::where('slug', 'kopi-senja')->sole()->user_id)->toBe($this->ana->id)
        ->and(DB::table('bio_slug_holds')->where('slug', 'kopi-senja')->value('released_at'))->toBeNull();
    expect(askForSlug($this->budi, 'kopi-senja'))->not->toContain('on hold'); // in use again: simply taken
});

test('the hold ends after 90 days', function () {
    $this->page->delete();
    $this->travel(89)->days();
    expect(askForSlug($this->budi, 'kopi-senja'))->not->toBeNull();
    $this->travel(2)->days();
    expect(askForSlug($this->budi, 'kopi-senja'))->toBeNull();
    $this->artisan('privacy:prune')->assertSuccessful();
    expect(DB::table('bio_slug_holds')->where('slug', 'kopi-senja')->exists())->toBeFalse();
});

test('a renamed page gives up the old address the same way, and can go back to it', function () {
    $this->actingAs($this->ana)->putJson('/bio/kopi-senja', ['slug' => 'kopi-pagi'])->assertOk();
    expect(askForSlug($this->budi, 'kopi-senja'))->toContain('on hold until')
        ->and(askForSlug($this->budi, 'kopi-pagi'))->not->toBeNull();
    $this->actingAs($this->ana)->putJson('/bio/kopi-pagi', ['slug' => 'kopi-senja'])->assertOk();
    expect(askForSlug($this->budi, 'kopi-pagi'))->toContain('on hold until');
});

test('new page, wizard, rename and import all refuse an address on hold, in the language of the member', function () {
    $this->page->delete();
    BioPage::create(['user_id' => $this->budi->id, 'slug' => 'budis-page', 'title' => 'Budi']);
    Http::fake();
    $this->actingAs($this->budi);
    $this->postJson('/bio', ['slug' => 'kopi-senja', 'title' => 'T'])->assertStatus(422)->assertJsonValidationErrors('slug');
    $this->postJson('/bio/wizard', ['slug' => 'kopi-senja', 'title' => 'T'])->assertStatus(422)->assertJsonValidationErrors('slug');
    $this->putJson('/bio/budis-page', ['slug' => 'kopi-senja'])->assertStatus(422)->assertJsonValidationErrors('slug');
    $this->postJson('/bio/import', ['linktree' => 'linktr.ee/x', 'slug' => 'kopi-senja'])->assertStatus(422)->assertJsonValidationErrors('slug');
    Http::assertNothingSent();
    $message = $this->withCredentials()->withUnencryptedCookie('hop_lang', 'id')->getJson('/bio/check-slug?slug=kopi-senja')->json('message');
    expect($message)->toContain('ditahan sampai')->toContain(now()->addDays(90)->locale('id')->isoFormat('LL'));
});

test('a copy skips an address on hold', function () {
    BioLimits::save(['bio.max_pages_per_user' => 5]);
    BioPage::create(['user_id' => $this->ana->id, 'slug' => 'budicopy', 'title' => 'x'])->delete();
    BioPage::create(['user_id' => $this->budi->id, 'slug' => 'budi', 'title' => 'Budi']);
    $this->actingAs($this->budi)->post('/bio/budi/duplicate')->assertRedirect();
    expect(BioPage::where('user_id', $this->budi->id)->where('slug', 'like', 'budicopy%')->sole()->slug)->toBe('budicopy2');
});

test('after an account deletion only the address and the date are left, also when the hub removed the pages first', function (bool $hubFirst) {
    BioPage::create(['user_id' => $this->ana->id, 'slug' => 'second-page', 'title' => 'x'])->delete();
    if ($hubFirst) {
        DB::table('bio_pages')->where('user_id', $this->ana->id)->delete();
        expect(askForSlug($this->budi, 'kopi-senja'))->toContain('on hold until'); // the event is still on its way
    }
    app(HopBioController::class)->purgeAccount($this->ana->id);
    $rows = DB::table('bio_slug_holds')->whereIn('slug', ['kopi-senja', 'second-page'])->get();
    expect($rows)->toHaveCount(2);
    foreach ($rows as $row) {
        expect($row->user_id)->toBeNull()->and($row->released_at)->not->toBeNull();
    }
    expect(askForSlug($this->budi, 'kopi-senja'))->toContain('on hold until');
})->with(['BioHop hears first' => false, 'hub removes the rows first' => true]);

test('an address whose release was missed starts its 90 days at the next clean-up', function () {
    DB::table('bio_pages')->where('slug', 'kopi-senja')->delete();
    DB::table('users')->where('id', $this->ana->id)->delete();
    $this->artisan('privacy:prune')->assertSuccessful();
    $row = DB::table('bio_slug_holds')->where('slug', 'kopi-senja')->first();
    expect($row->released_at)->not->toBeNull()->and($row->user_id)->toBeNull();
});

test('a page moved to another account moves its address', function () {
    $this->page->forceFill(['user_id' => $this->budi->id])->save();
    expect((int) DB::table('bio_slug_holds')->where('slug', 'kopi-senja')->value('user_id'))->toBe($this->budi->id);
    $this->page->delete();
    expect(askForSlug($this->budi, 'kopi-senja'))->toBeNull()->and(askForSlug($this->ana, 'kopi-senja'))->toContain('on hold until');
});

test('the address of a page a moderator removed is closed to everybody, its owner too', function () {
    $this->page->removedByModeration = true;
    $this->page->delete();
    expect(askForSlug($this->ana, 'kopi-senja'))->toContain('on hold until')->and(askForSlug($this->budi, 'kopi-senja'))->toContain('on hold until');
});

test('deleting or renaming a page a moderator switched off does not give its address back', function (bool $rename) {
    AbuseFlag::create(['subject_type' => 'bio_page', 'subject_id' => $this->page->id, 'user_id' => $this->ana->id, 'score' => 0, 'signals' => [],
        'action' => AbuseFlag::ACTION_DISABLED, 'status' => AbuseFlag::STATUS_CONFIRMED, 'summary' => 'x']);
    $rename ? $this->page->forceFill(['slug' => 'other-name'])->save() : $this->page->delete();
    expect(askForSlug($this->ana, 'kopi-senja'))->toContain('on hold until');
})->with(['deleted' => false, 'renamed' => true]);

test('pages work before the table exists', function () {
    Schema::drop('bio_slug_holds');
    expect(SlugHold::until('kopi-senja', null))->toBeNull();
    $this->actingAs($this->budi)->post('/bio', ['slug' => 'fresh-page', 'title' => 'T'])->assertSessionHasNoErrors();
    expect(BioPage::where('slug', 'fresh-page')->exists())->toBeTrue();
});
