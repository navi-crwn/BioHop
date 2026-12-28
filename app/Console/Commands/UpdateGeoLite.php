<?php

namespace App\Console\Commands;

use GeoIp2\Database\Reader;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;

/**
 * Downloads the file that says in which country a visitor is (LocalMmdbProvider), so no visitor address leaves the server.
 * DB-IP Lite (free, no account, CC BY 4.0), or MaxMind GeoLite2 when GEOLITE_LICENSE_KEY is set.
 */
class UpdateGeoLite extends Command
{
    protected $signature = 'geolite:update';

    protected $description = 'Download the local location database (DB-IP Lite, or MaxMind GeoLite2 with a license key)';

    /** A path set in .env (GEOLITE_CITY_DB) belongs to somebody else, for example LinkHop on the same server. */
    public static function ownFile(): bool
    {
        return config('services.geolite.city_db') === storage_path('app/GeoLite2-City.mmdb');
    }

    /** Behind Cloudflare the country comes with the request, and 130 MB on disk would be for nothing. */
    public static function wanted(): bool
    {
        return self::ownFile() && config('app.trusted_proxies') !== 'cloudflare';
    }

    public function handle(): int
    {
        $target = (string) config('services.geolite.city_db');
        if (! self::ownFile()) {
            $this->info("GEOLITE_CITY_DB points to {$target}; that file is only read here, nothing was downloaded.");

            return self::SUCCESS;
        }
        File::ensureDirectoryExists(dirname($target));
        $new = $target.'.new';
        try {
            $ok = config('services.geolite.license_key') ? $this->maxmind($new) : $this->dbip($new);
            if ($ok) {
                (new Reader($new))->metadata(); // a cut-off download never replaces a good file
                File::move($new, $target);
            }
        } catch (\Throwable $e) {
            // the message of a failed request holds its address, and that holds the license key
            $this->error('The location database could not be updated: '.class_basename($e));
            $ok = false;
        }
        File::delete($new);
        $ok ? $this->info('Location database updated.') : $this->error('No location database was downloaded.');

        return $ok ? self::SUCCESS : self::FAILURE;
    }

    private function dbip(string $to): bool
    {
        $gz = $to.'.gz';
        try {
            // Published monthly; fall back to last month early in the month.
            foreach ([now(), now()->subMonthNoOverflow()] as $month) {
                if (! Http::timeout(300)->sink($gz)->get("https://download.db-ip.com/free/dbip-city-lite-{$month->format('Y-m')}.mmdb.gz")->ok()) {
                    continue;
                }
                // Piece by piece: the file is about 130 MB unpacked.
                $in = gzopen($gz, 'rb');
                $out = fopen($to, 'wb');
                while (! gzeof($in)) {
                    fwrite($out, gzread($in, 1 << 20));
                }
                gzclose($in);
                fclose($out);

                return true;
            }

            return false;
        } finally {
            File::delete($gz);
        }
    }

    private function maxmind(string $to): bool
    {
        $gz = $to.'.tar.gz';
        $dir = $to.'.unpack';
        try {
            if (! Http::timeout(300)->sink($gz)->get('https://download.maxmind.com/app/geoip_download', [
                'edition_id' => 'GeoLite2-City', 'license_key' => config('services.geolite.license_key'), 'suffix' => 'tar.gz',
            ])->ok()) {
                return false;
            }
            (new \PharData($gz))->extractTo($dir, null, true);
            $file = collect(File::allFiles($dir))->first(fn ($file) => $file->getExtension() === 'mmdb');

            return $file && File::move($file->getPathname(), $to);
        } finally {
            File::delete($gz);
            File::deleteDirectory($dir);
        }
    }
}
