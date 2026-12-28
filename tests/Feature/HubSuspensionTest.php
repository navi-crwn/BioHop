<?php

use App\Models\AbuseFlag;
use App\Models\Role;
use App\Models\User;
use App\Support\HopSignature;
use Hop\Bio\Models\BioPage;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

/*
| abuse:scan suspends through the hub (POST /api/hop/accounts/suspend). With the hub down or older it writes the status
| itself, as before, and asks again on the next scan. Nobody who holds a role is ever suspended.
*/

const BIO_SUSPEND_SECRET = 'biohop-suspend-secret-at-least-32-bytes';

beforeEach(function () {
    config(['hop-auth.secret' => BIO_SUSPEND_SECRET, 'hop.hub_url' => 'https://hub.test', 'safety.thresholds.suspend_user' => 1, 'safety.thresholds.disable' => 1]);
    DB::table('domain_blacklist')->insert(['domain' => 'evil-shop.example', 'created_at' => now(), 'updated_at' => now()]);
});

function abuser(): User
{
    $user = User::factory()->create();
    $page = BioPage::create(['user_id' => $user->id, 'slug' => 'abuser'.$user->id, 'title' => 'x', 'is_published' => true]);
    $page->links()->create(['type' => 'link', 'title' => 'Win', 'url' => 'https://evil-shop.example/win', 'order' => 0, 'is_active' => true]);

    return $user;
}

/** A hub that follows the contract, checks the signature, and answers $status. */
function suspendHub(int $status, array $body = ['ok' => true]): void
{
    Http::swap(new Factory);
    Http::fake(['https://hub.test/api/hop/accounts/suspend' => function ($request) use ($status, $body) {
        $h = fn (string $name) => $request->header($name)[0];
        $signed = HopSignature::stringToSign('biohop', $h('X-HOP-Timestamp'), $h('X-HOP-Nonce'), 'POST', '/api/hop/accounts/suspend', $request->body());
        if (! hash_equals(HopSignature::b64(hash_hmac('sha256', $signed, BIO_SUSPEND_SECRET, true)), $h('X-HOP-Signature'))) {
            return Http::response(['ok' => false, 'error' => 'bad_signature'], 401);
        }
        if ($status === 200) {
            User::whereKey($request['sub'])->update(['status' => 'suspended']);
        }

        return Http::response($body, $status);
    }]);
}

test('the hub suspends, with who and why', function () {
    suspendHub(200);
    $user = abuser();
    $this->artisan('abuse:scan', ['--full' => true])->assertSuccessful();
    Http::assertSent(fn ($r) => $r['sub'] === (string) $user->id && str_contains($r['reason'], 'abuse scan') && str_contains($r['source'], 'biohop'));
    expect($user->fresh()->isSuspended())->toBeTrue()
        // not found while the account is suspended, and still published for when it is restored
        ->and(BioPage::where('user_id', $user->id)->sole()->is_published)->toBeTrue()
        ->and(DB::table('bio_pending_suspensions')->count())->toBe(0);
    $this->get('/b/abuser'.$user->id)->assertNotFound();
});

test('with an older hub or no hub the scan suspends as before and asks again later', function (?int $status) {
    $status === null ? Http::fake(fn () => throw new ConnectionException('down')) : suspendHub($status, ['message' => 'Not found']);
    $user = abuser();
    $this->artisan('abuse:scan', ['--full' => true])->assertSuccessful();
    expect($user->fresh()->isSuspended())->toBeTrue()->and(DB::table('bio_pending_suspensions')->pluck('user_id')->all())->toBe([$user->id]);

    suspendHub(200);
    $this->artisan('abuse:scan')->assertSuccessful();
    Http::assertSentCount(1);
    expect(DB::table('bio_pending_suspensions')->count())->toBe(0);
})->with(['older hub' => 404, 'hub in trouble' => 503, 'hub down' => null]);

test('an account an administrator activated in the meantime is not suspended again', function () {
    suspendHub(503);
    $user = abuser();
    $this->artisan('abuse:scan', ['--full' => true]);
    $user->fresh()->forceFill(['status' => 'active'])->save();
    suspendHub(200);
    $this->artisan('abuse:scan')->assertSuccessful();
    Http::assertNothingSent();
    expect($user->fresh()->isSuspended())->toBeFalse()->and(DB::table('bio_pending_suspensions')->count())->toBe(0);
});

test('nobody who holds a role is suspended, whoever finds the role', function () {
    suspendHub(409, ['error' => 'protected_account']);
    $support = abuser();
    Role::create(['user_id' => $support->id, 'role' => 'support']);
    $hubKnows = abuser();
    $this->artisan('abuse:scan', ['--full' => true])->assertSuccessful();
    Http::assertSentCount(1); // the role in the shared table is enough: the hub is not even asked
    foreach ([$support, $hubKnows] as $user) {
        expect($user->fresh()->isSuspended())->toBeFalse()
            ->and(AbuseFlag::where('subject_type', 'user')->where('subject_id', $user->id)->sole()->action)->toBe(AbuseFlag::ACTION_FLAGGED);
    }
});

test('a suspension written here is taken back when the hub says the account is protected', function () {
    suspendHub(503);
    $user = abuser();
    $this->artisan('abuse:scan', ['--full' => true]);
    suspendHub(409, ['error' => 'protected_account']);
    $this->artisan('abuse:scan');
    expect($user->fresh()->isSuspended())->toBeFalse()->and(DB::table('bio_pending_suspensions')->count())->toBe(0);
});

test('a dry run asks nobody', function () {
    suspendHub(200);
    $user = abuser();
    $this->artisan('abuse:scan', ['--full' => true, '--dry-run' => true])->assertSuccessful();
    Http::assertNothingSent();
    expect($user->fresh()->isSuspended())->toBeFalse();
});
