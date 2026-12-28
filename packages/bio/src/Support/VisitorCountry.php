<?php

namespace Hop\Bio\Support;

use Hop\Bio\Contracts\GeoLookup;
use Illuminate\Http\Request;

/**
 * Where a visitor is: the country Cloudflare puts on a request (CF-IPCountry), else what the host app finds (GeoLookup).
 * The header costs no lookup and the address goes nowhere. It is only believed when the request came through a trusted
 * proxy (TRUSTED_PROXIES); otherwise a visitor could have typed it.
 */
class VisitorCountry
{
    /** A two-letter country, or null when there is no header or Cloudflare does not name one (XX, or T1 for Tor). */
    public static function header(Request $request): ?string
    {
        if (! $request->isFromTrustedProxy()) {
            return null;
        }
        $code = strtoupper(trim((string) $request->headers->get('CF-IPCountry')));

        return $code !== 'XX' && preg_match('/^[A-Z]{2}$/', $code) ? $code : null;
    }

    public static function of(Request $request): ?string
    {
        return self::header($request) ?? self::lookup((string) $request->ip());
    }

    private static function lookup(string $ip): ?string
    {
        try {
            return $ip === '' ? null : app(GeoLookup::class)->country($ip);
        } catch (\Throwable) {
            return null;
        }
    }
}
