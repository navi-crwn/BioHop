<?php

namespace App\Http\Middleware;

use App\Models\IpBan;
use App\Support\VisitorHash;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\HttpFoundation\Response;

class CheckIpBan
{
    public function handle(Request $request, Closure $next): Response
    {
        // The ip_bans table belongs to the shared hub database and is made by LinkHop's migrations. Without it (BioHop
        // on a hub where LinkHop is not installed, INST-02) there is nothing to check: never a 500. Stopgap until the
        // installer creates the table itself; the answer is cached so the hot path asks the schema once a minute.
        if (! self::tableExists()) {
            return $next($request);
        }
        $ip = $request->ip();
        $ban = cache()->remember('ip-ban:'.VisitorHash::make($ip), 60, function () use ($ip) {
            return IpBan::where('ip_address', $ip)->first();
        });
        if ($ban) {
            if ($ban->isExpired()) {
                $ban->delete();
            } else {
                abort(Response::HTTP_FORBIDDEN, 'Your IP is temporarily blocked.');
            }
        }

        return $next($request);
    }

    public static function tableExists(): bool
    {
        return (bool) cache()->remember('ip-ban:table-exists', 60, fn () => Schema::hasTable((new IpBan)->getTable()) ? 1 : 0);
    }
}
