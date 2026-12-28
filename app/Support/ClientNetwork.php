<?php

namespace App\Support;

/**
 * Who counts as one visitor for a limit or a ban. An IPv4 address counts whole. An IPv6 connection has a whole /64
 * (2^64 addresses) to itself, so its first 64 bits count: otherwise every request can come from a fresh address.
 * An IPv4 address written the IPv6 way (::ffff:203.0.113.9) is that IPv4 address.
 *
 * Every limiter, ban lookup and ban write goes through here. Counting visitors (App\Support\VisitorHash) does not.
 */
final class ClientNetwork
{
    /** "203.0.113.9" or "2001:db8:1:2::/64". Also reads what a ban row may hold: an address, that same form, or 16 hex digits and /64. */
    public static function key(?string $ip): string
    {
        $ip = strtolower(trim((string) $ip));
        if (preg_match('#^([0-9a-f]{16})/64$#', $ip, $m)) {
            $packed = hex2bin($m[1].str_repeat('0', 16));
        } else {
            $packed = @inet_pton(preg_replace('#/64$#', '', $ip));
        }
        if ($packed === false || strlen($packed) === 4) {
            return $ip;
        }
        if (str_starts_with($packed, str_repeat("\0", 10)."\xFF\xFF")) {
            return (string) inet_ntop(substr($packed, 12));
        }

        return inet_ntop(substr($packed, 0, 8).str_repeat("\0", 8)).'/64';
    }

    /** The key for a counter or a cache entry: keyed like VisitorHash, so no address is written down. The same value as before for IPv4. */
    public static function hash(?string $ip): string
    {
        return substr(hash_hmac('sha256', self::key($ip), (string) config('app.key')), 0, 40);
    }
}
