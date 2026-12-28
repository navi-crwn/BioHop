<?php

namespace App\Support;

/**
 * Services on the internet that can tell where a visitor is or whether they use a VPN. Asking one hands it the visitor's
 * IP address, so each is off until the operator switches it on by name (SEND_VISITOR_IP_TO_... in .env,
 * config/services.php). An API key alone switches nothing on.
 */
class OutsideLookups
{
    public static function allowed(string $service): bool
    {
        return (bool) config('services.visitor_lookups.'.$service, false);
    }

    /** The services that are switched on, by address, for the privacy page. @return list<string> */
    public static function hosts(): array
    {
        $hosts = ['freeipapi' => 'freeipapi.com', 'ipapico' => 'ipapi.co', 'ipinfo' => 'ipinfo.io', 'abstractapi' => 'abstractapi.com'];

        return array_values(array_filter($hosts, self::allowed(...), ARRAY_FILTER_USE_KEY));
    }
}
