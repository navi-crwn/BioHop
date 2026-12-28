<?php

use App\Models\AbuseFlag;
use App\Models\HopApp;
use App\Models\User;
use App\Support\HopSignature;
use Hop\Bio\Models\BioPage;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

/*
| "Restore" in Imperium on the finding that an account was suspended by the scan. The hub suspended it in every app, so
| the hub has to lift it; a write to the shared table leaves the apps with their own database refusing the account.
*/

const RESTORE_HUB = 'https://hub.test/api/hop/accounts/activate';
const RESTORE_KEY = 'imperium-secret-that-is-long-enough-1234';

beforeEach(function () {
    config(['hop-auth.secret' => str_repeat('k', 40), 'hop.hub_url' => 'https://hub.test']);
    HopApp::factory()->imperium(RESTORE_KEY)->create();
    $this->user = User::factory()->create(['status' => User::STATUS_SUSPENDED]);
    $this->flag = AbuseFlag::create(['subject_type' => 'user', 'subject_id' => $this->user->id, 'user_id' => $this->user->id, 'score' => 100, 'signals' => [],
        'action' => AbuseFlag::ACTION_SUSPENDED, 'status' => AbuseFlag::STATUS_OPEN, 'summary' => 'x']);
});

function restoreFinding(AbuseFlag $flag, array $body = [])
{
    $path = "/api/hop/reports/flag/{$flag->id}/actions";
    $json = json_encode(['action' => 'restore'] + $body);
    [$ts, $nonce] = [(string) time(), HopSignature::b64(random_bytes(16))];
    $signature = HopSignature::b64(hash_hmac('sha256', HopSignature::stringToSign('imperium', $ts, $nonce, 'POST', $path, $json), RESTORE_KEY, true));

    return test()->call('POST', $path, [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json', 'HTTP_X_HOP_APP' => 'imperium',
        'HTTP_X_HOP_TIMESTAMP' => $ts, 'HTTP_X_HOP_NONCE' => $nonce, 'HTTP_X_HOP_ACTOR' => '7', 'HTTP_X_HOP_SIGNATURE' => $signature], $json);
}

function activateHub(int $status, array $body): void
{
    Http::swap(new Factory);
    Http::fake([RESTORE_HUB => function ($request) use ($status, $body) {
        $h = fn (string $name) => $request->header($name)[0];
        $signed = HopSignature::stringToSign('biohop', $h('X-HOP-Timestamp'), $h('X-HOP-Nonce'), 'POST', '/api/hop/accounts/activate', $request->body());
        expect($h('X-HOP-Signature'))->toBe(HopSignature::b64(hash_hmac('sha256', $signed, str_repeat('k', 40), true)));
        if ($status === 200) {
            User::whereKey($request['sub'])->toBase()->update(['status' => User::STATUS_ACTIVE]);
        }

        return Http::response($body, $status);
    }, '*' => Http::response([], 500)]);
}

test('restoring an account asks the hub, and its pages are back', function () {
    BioPage::create(['user_id' => $this->user->id, 'slug' => 'back-again', 'title' => 'Back again', 'is_published' => true]);
    $this->get('/b/back-again')->assertNotFound();
    activateHub(200, ['ok' => true, 'data' => ['status' => 'active', 'changed' => true]]);

    restoreFinding($this->flag, ['reason' => 'my mistake'])->assertOk()->assertJsonPath('data.status', 'dismissed');
    Http::assertSent(fn ($r) => $r->url() === RESTORE_HUB && $r->header('X-HOP-Actor')[0] === '7'
        && $r->data() === ['sub' => (string) $this->user->id, 'reason' => 'my mistake', 'source' => 'biohop:finding-restored']);
    expect($this->user->fresh()->isSuspended())->toBeFalse()->and(DB::table('bio_pending_suspensions')->count())->toBe(0);
    $this->get('/b/back-again')->assertOk();

    // pressed again: the finding is closed, the hub is not asked twice
    restoreFinding($this->flag)->assertOk();
    Http::assertSentCount(1);
});

test('a hub that is down or older: restored here at once, and the next scan asks the hub again', function (int $status, array $body) {
    DB::table('bio_pending_suspensions')->insert(['user_id' => $this->user->id, 'action' => 'suspend', 'reason' => 'old', 'created_at' => now()]);
    activateHub($status, $body);
    restoreFinding($this->flag)->assertOk();
    expect($this->user->fresh()->isSuspended())->toBeFalse()
        ->and($this->flag->fresh()->status)->toBe(AbuseFlag::STATUS_DISMISSED)
        ->and(DB::table('bio_pending_suspensions')->pluck('action', 'user_id')->all())->toBe([$this->user->id => 'activate']);

    activateHub(200, ['ok' => true]);
    $this->artisan('abuse:scan')->assertSuccessful();
    Http::assertSent(fn ($r) => $r->url() === RESTORE_HUB && $r['sub'] === (string) $this->user->id);
    expect(DB::table('bio_pending_suspensions')->count())->toBe(0);
})->with([
    'older hub' => [404, ['message' => 'The route api/hop/accounts/activate could not be found.']],
    'hub in trouble' => [503, []],
]);

test('suspended again before the hub could be asked: the restore is forgotten', function () {
    activateHub(503, []);
    restoreFinding($this->flag)->assertOk();
    $this->user->fresh()->forceFill(['status' => User::STATUS_SUSPENDED])->save();
    activateHub(200, ['ok' => true]);
    $this->artisan('abuse:scan')->assertSuccessful();
    Http::assertNothingSent();
    expect($this->user->fresh()->isSuspended())->toBeTrue()->and(DB::table('bio_pending_suspensions')->count())->toBe(0);
});

test('a suspension an administrator decided is not lifted, and the finding stays open', function () {
    activateHub(409, ['ok' => false, 'error' => 'suspended_by_admin']);
    restoreFinding($this->flag)->assertStatus(409)->assertJsonPath('error', 'suspended_by_admin');
    expect($this->user->fresh()->isSuspended())->toBeTrue()
        ->and($this->flag->fresh()->status)->toBe(AbuseFlag::STATUS_OPEN)
        ->and(DB::table('bio_pending_suspensions')->count())->toBe(0);
});

test('restoring a finding that only asked for a look does not touch the account', function () {
    Http::fake();
    $this->flag->update(['action' => AbuseFlag::ACTION_FLAGGED]);
    restoreFinding($this->flag)->assertOk();
    Http::assertNothingSent();
    expect($this->user->fresh()->isSuspended())->toBeTrue();
});

test('the pages of a suspended account are not in the sitemap', function () {
    indexablePage($this->user, 'in-the-sitemap');
    expect($this->get('/sitemap.xml')->assertOk()->getContent())->not->toContain('in-the-sitemap');
    $this->user->forceFill(['status' => User::STATUS_ACTIVE])->save();
    Cache::flush();
    expect($this->get('/sitemap.xml')->getContent())->toContain('in-the-sitemap');
});
