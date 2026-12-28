<?php

namespace App\Models;

use App\Support\ClientNetwork;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class IpBan extends Model
{
    use HasFactory;

    protected $fillable = [
        'ip_address',
        'reason',
        'expires_at',
    ];

    protected $casts = [
        'expires_at' => 'datetime',
    ];

    /**
     * The ban that covers this address: the same IPv4 address, or for IPv6 any ban inside the same /64. A ban stored as one
     * full IPv6 address (all bans before this) therefore holds for the whole connection it was given to.
     */
    public static function covering(?string $ip): ?self
    {
        $key = ClientNetwork::key($ip);
        if (! str_ends_with($key, '/64')) {
            return self::whereIn('ip_address', array_unique([$key, '::ffff:'.$key, (string) $ip]))->get()
                ->sortBy(fn (self $ban) => $ban->isExpired())->first();
        }
        $packed = inet_pton(substr($key, 0, -3));
        // Only the bans of the same provider block are read, through the index on the column: with and without leading zeros.
        [, $first, $second] = unpack('n2', $packed);

        return self::where(fn ($q) => $q->where('ip_address', 'like', dechex($first).':'.($second ? dechex($second).':' : '').'%')
            ->orWhere('ip_address', 'like', sprintf('%04x:%04x:', $first, $second).'%')
            ->orWhere('ip_address', bin2hex(substr($packed, 0, 8)).'/64'))->get()
            ->filter(fn (self $ban) => ClientNetwork::key($ban->ip_address) === $key)
            ->sortBy(fn (self $ban) => $ban->isExpired())->first();
    }

    public function isExpired(): bool
    {
        return $this->expires_at !== null && now()->greaterThan($this->expires_at);
    }
}
