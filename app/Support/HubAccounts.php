<?php

namespace App\Support;

use App\Models\User;
use Hop\Auth\Ticket;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

/**
 * Suspending an account goes through the hub (POST /api/hop/accounts/suspend, signed with this app's secret): it ends
 * sessions, revokes keys and tells the other apps, which a write to users.status does not. While the hub is down, or
 * older than that address, the status is written here as before and the hub is asked again on the next scan.
 */
final class HubAccounts
{
    public const DONE = 'done';

    /** Someone with a role, or the owner: never suspended by a scan. */
    public const PROTECTED = 'protected';

    /** Written here; the hub still has to hear about it. */
    public const PENDING = 'pending';

    public static function suspend(User $user, string $reason): string
    {
        if ($user->roleNames() !== []) {
            return self::PROTECTED;
        }
        $answer = self::ask($user->id, $reason);
        if ($answer === self::PENDING) {
            $user->forceFill(['status' => User::STATUS_SUSPENDED])->save();
            DB::table('bio_pending_suspensions')->updateOrInsert(['user_id' => $user->id], ['reason' => $reason, 'created_at' => now()]);
        }

        return $answer;
    }

    /** Asks the hub again for what it has not heard. Returns how many are settled. */
    public static function retryPending(): int
    {
        $settled = 0;
        foreach (DB::table('bio_pending_suspensions')->orderBy('created_at')->limit(50)->get() as $row) {
            $user = User::find($row->user_id);
            // Account gone, or an administrator activated it in the meantime: their decision stands.
            $answer = $user?->isSuspended() ? self::ask($user->id, $row->reason) : self::DONE;
            if ($answer === self::PENDING) {
                break; // still down; the others would only wait for the same timeout
            }
            if ($answer === self::PROTECTED) {
                $user->forceFill(['status' => User::STATUS_ACTIVE])->save();
            }
            DB::table('bio_pending_suspensions')->where('user_id', $row->user_id)->delete();
            $settled++;
        }

        return $settled;
    }

    private static function ask(int $userId, string $reason): string
    {
        $secret = Ticket::resolveSecrets()[0] ?? null;
        $hub = rtrim((string) config('hop.hub_url'), '/');
        if ($secret === null || $hub === '') {
            return self::PENDING;
        }
        $app = (string) config('hop-auth.app', 'biohop');
        $path = '/api/hop/accounts/suspend';
        $body = (string) json_encode(['sub' => (string) $userId, 'reason' => $reason, 'source' => 'biohop:abuse-scan'], JSON_UNESCAPED_SLASHES);
        $ts = (string) time();
        $nonce = HopSignature::b64(random_bytes(16));
        // The signature covers the path as the hub sees it, also when the hub lives in a folder.
        $signed = rtrim((string) parse_url($hub, PHP_URL_PATH), '/').$path;
        try {
            $response = Http::timeout(8)->connectTimeout(3)->acceptJson()->withOptions(['allow_redirects' => false])->withHeaders([
                'X-HOP-App' => $app,
                'X-HOP-Timestamp' => $ts,
                'X-HOP-Nonce' => $nonce,
                'X-HOP-Actor' => 'system',
                'X-HOP-Signature' => HopSignature::b64(hash_hmac('sha256', HopSignature::stringToSign($app, $ts, $nonce, 'POST', $signed, $body), $secret, true)),
            ])->withBody($body, 'application/json')->post($hub.$path);
        } catch (\Throwable $e) {
            report($e);

            return self::PENDING;
        }

        return match (true) {
            $response->successful() => self::DONE,
            $response->status() === 409 && $response->json('error') === 'protected_account' => self::PROTECTED,
            default => self::PENDING, // 404: an older hub without this address
        };
    }
}
