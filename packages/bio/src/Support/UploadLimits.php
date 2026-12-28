<?php

namespace Hop\Bio\Support;

use Illuminate\Http\UploadedFile;

/**
 * How big an uploaded file may be, per kind. The one place for the server's checks, the editor's check before the upload
 * and the sentences that name the size. PHP refuses a file over its own limit before BioHop sees it (public/.user.ini
 * brings limits that fit the numbers below), so on a server with smaller limits the smaller number is what counts here too.
 */
final class UploadLimits
{
    /** Kilobytes. Pictures are shrunk before they are stored, except the QR logo, which is kept as it is. */
    public const KB = [
        'avatar' => 8192,
        'image' => 10240,   // picture blocks, carousel, cover, background, share picture, favicon
        'thumbnail' => 4096,
        'icon' => 4096,
        'logo' => 1024,
        'audio' => 12288,
        'pdf' => 15360,
    ];

    /** What PHP takes on this server, in bytes. Null: read it from PHP; set in tests to play a server with small limits. */
    public static ?int $serverBytes = null;

    public static function kb(string $kind): int
    {
        // On the command line (tests, the queue) nothing is uploaded, and php.ini says nothing about the web server there.
        $server = self::$serverBytes ?? (PHP_SAPI === 'cli' ? PHP_INT_MAX : (int) UploadedFile::getMaxFilesize());

        return max(1, min(self::KB[$kind], intdiv($server, 1024)));
    }

    /** The size as a person reads it, in megabytes: 8, 1.5. */
    public static function mb(string $kind): string
    {
        return (string) round(self::kb($kind) / 1024, 1);
    }

    /** "Pictures can be up to 8 MB.", in the member's language. */
    public static function message(string $kind): string
    {
        return in_array($kind, ['audio', 'pdf'], true)
            ? __('This file can be up to :size MB.', ['size' => self::mb($kind)])
            : __('Pictures can be up to :size MB.', ['size' => self::mb($kind)]);
    }

    /**
     * Validation messages for a file field: over our limit ("max") and refused by PHP before it got here ("uploaded").
     *
     * @return array<string, string>
     */
    public static function messages(string $field, string $kind): array
    {
        return [$field.'.max' => self::message($kind), $field.'.uploaded' => self::message($kind)];
    }

    /** @return array<string, int> bytes per kind, for the editor's own check before it sends a file */
    public static function bytes(): array
    {
        return array_map(fn (string $kind) => self::kb($kind) * 1024, array_combine(array_keys(self::KB), array_keys(self::KB)));
    }
}
