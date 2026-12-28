<?php

namespace Hop\Bio\Models;

use App\Support\ClientNetwork;
use Illuminate\Database\Eloquent\Model;

class BioPollVote extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['bio_link_id', 'option_index', 'voter_hash'];

    protected $hidden = ['voter_hash'];

    /**
     * A keyed hash of network (App\Support\ClientNetwork) and browser: enough to stop a second vote from the same device,
     * useless for finding anyone.
     */
    public static function voterHash(?string $ip, ?string $userAgent): string
    {
        return self::hash(ClientNetwork::key($ip), $userAgent);
    }

    /** What this visitor may have voted under: votes from before the network counted hold the full IPv6 address. @return list<string> */
    public static function voterHashes(?string $ip, ?string $userAgent): array
    {
        return array_values(array_unique([self::voterHash($ip, $userAgent), self::hash((string) $ip, $userAgent)]));
    }

    private static function hash(string $address, ?string $userAgent): string
    {
        return substr(hash_hmac('sha256', $address.'|'.(string) $userAgent, (string) config('app.key')), 0, 40);
    }
}
