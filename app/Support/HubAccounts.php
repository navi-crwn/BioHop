<?php

namespace App\Support;

use App\Models\User;
use Hop\Auth\Ticket;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * Suspending an account, and lifting a suspension of the scan, goes through the hub (POST /api/hop/accounts/suspend and
 * /activate, signed with this app's secret): it tells the other apps, ends sessions and revokes keys, which a write to
 * users.status does not. While the hub is down, or older than those addresses, the status is written here as before and
 * the hub is asked again on the next scan.
 */
final class HubAccounts
{
    public const DONE = 'done';

    /** Someone with a role, or the owner: never suspended by a scan. */
    public const PROTECTED = 'protected';

    /** The last suspension is an administrator's own decision, not the scan's: only an administrator lifts it, at the hub. */
    public const BY_ADMIN = 'suspended_by_admin';

    /** The hub has no such account. */
    public const UNKNOWN = 'unknown';

    /** Written here; the hub still has to hear about it. */
    public const PENDING = 'pending';

    public static function suspend(User $user, string $reason): string
    {
        if ($user->roleNames() !== []) {
            return self::PROTECTED;
        }
        $answer = self::ask('suspend', $user->id, $reason);
        if ($answer === self::PENDING) {
            $user->forceFill(['status' => User::STATUS_SUSPENDED])->save();
            self::remember($user->id, 'suspend', $reason);
        }

        return $answer;
    }

    /** Lifts a suspension of the scan. $actor: the administrator's account id, as Imperium sent it. */
    public static function activate(User $user, string $reason, string $actor = 'system'): string
    {
        $answer = self::ask('activate', $user->id, $reason, $actor);
        if ($answer === self::BY_ADMIN) {
            return $answer;
        }
        if ($answer !== self::DONE) {
            $user->forceFill(['status' => User::STATUS_ACTIVE])->save();
        }
        // Whatever the hub had not heard yet about this account is out of date now.
        DB::table('bio_pending_suspensions')->where('user_id', $user->id)->delete();
        if ($answer === self::PENDING) {
            self::remember($user->id, 'activate', $reason);
        }

        return $answer;
    }

    private static function remember(int $userId, string $what, string $reason): void
    {
        DB::table('bio_pending_suspensions')->updateOrInsert(['user_id' => $userId], ['action' => $what, 'reason' => Str::limit($reason, 250, ''), 'created_at' => now()]);
    }

    /** Asks the hub again for what it has not heard. Returns how many are settled. */
    public static function retryPending(): int
    {
        $settled = 0;
        foreach (DB::table('bio_pending_suspensions')->orderBy('created_at')->limit(50)->get() as $row) {
            $user = User::find($row->user_id);
            // Account gone, or an administrator decided otherwise in the meantime: their decision stands.
            $wanted = $user && $user->isSuspended() === ($row->action === 'suspend');
            $answer = $wanted ? self::ask($row->action, $user->id, $row->reason) : self::DONE;
            if ($answer === self::PENDING) {
                break; // still down; the others would only wait for the same timeout
            }
            if ($answer === self::PROTECTED && $row->action === 'suspend') {
                $user->forceFill(['status' => User::STATUS_ACTIVE])->save();
            }
            DB::table('bio_pending_suspensions')->where('user_id', $row->user_id)->delete();
            $settled++;
        }

        return $settled;
    }

    private static function ask(string $what, int $userId, string $reason, string $actor = 'system'): string
    {
        $secret = Ticket::resolveSecrets()[0] ?? null;
        $hub = rtrim((string) config('hop.hub_url'), '/');
        if ($secret === null || $hub === '') {
            return self::PENDING;
        }
        $app = (string) config('hop-auth.app', 'biohop');
        $path = '/api/hop/accounts/'.$what;
        $body = (string) json_encode(['sub' => (string) $userId, 'reason' => $reason, 'source' => 'biohop:'.($what === 'suspend' ? 'abuse-scan' : 'finding-restored')], JSON_UNESCAPED_SLASHES);
        $ts = (string) time();
        $nonce = HopSignature::b64(random_bytes(16));
        // The signature covers the path as the hub sees it, also when the hub lives in a folder.
        $signed = rtrim((string) parse_url($hub, PHP_URL_PATH), '/').$path;
        try {
            $response = Http::timeout(8)->connectTimeout(3)->acceptJson()->withOptions(['allow_redirects' => false])->withHeaders([
                'X-HOP-App' => $app,
                'X-HOP-Timestamp' => $ts,
                'X-HOP-Nonce' => $nonce,
                'X-HOP-Actor' => $actor,
                'X-HOP-Signature' => HopSignature::b64(hash_hmac('sha256', HopSignature::stringToSign($app, $ts, $nonce, 'POST', $signed, $body), $secret, true)),
            ])->withBody($body, 'application/json')->post($hub.$path);
        } catch (\Throwable $e) {
            report($e);

            return self::PENDING;
        }

        $error = $response->json('error');

        return match (true) {
            $response->successful() => self::DONE,
            $response->status() === 409 && $error === 'protected_account' => self::PROTECTED,
            $response->status() === 409 && $error === 'suspended_by_admin' => self::BY_ADMIN,
            // A hub without this address answers 404 too, but without this code.
            $response->status() === 404 && $error === 'unknown_account' => self::UNKNOWN,
            default => self::PENDING,
        };
    }
}
