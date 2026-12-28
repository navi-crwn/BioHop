<?php

namespace Hop\Bio\Support;

/**
 * What a picture file says about where, when and with what it was made. BioHop publishes the file, so that goes: the GPS
 * position, the camera, the text notes, and whatever a phone hangs behind the picture (a motion photo has its own
 * position). Works on the parts of the file, not on the pixels, so the quality stays as it was.
 */
class PictureData
{
    /** PNG chunks a picture needs to look right; every other one (text, EXIF, time) is dropped. */
    private const PNG_KEEP = ['IHDR', 'PLTE', 'IDAT', 'IEND', 'tRNS', 'gAMA', 'cHRM', 'sRGB', 'iCCP', 'sBIT', 'bKGD', 'pHYs', 'hIST', 'sPLT', 'cICP', 'mDCV', 'cLLI', 'acTL', 'fcTL', 'fdAT'];

    /** The same picture without that data; null when the file cannot be followed to its end. */
    public static function strip(string $bytes): ?string
    {
        return match (true) {
            str_starts_with($bytes, "\xFF\xD8") => self::jpeg($bytes),
            str_starts_with($bytes, "\x89PNG\r\n\x1a\n") => self::png($bytes),
            str_starts_with($bytes, 'RIFF') && substr($bytes, 8, 4) === 'WEBP' => self::webp($bytes),
            str_starts_with($bytes, 'GIF8') => self::gif($bytes),
            default => null,
        };
    }

    /** How the camera was held (1 to 8, 1 is upright). Read here because not every server has PHP's exif extension. */
    public static function orientation(string $bytes): int
    {
        for ($i = 2, $n = strlen($bytes); $i + 4 <= $n && $bytes[$i] === "\xFF"; $i += 2 + $length) {
            $marker = ord($bytes[$i + 1]);
            if ($marker === 0xFF) {
                $length = -1; // a fill byte

                continue;
            }
            $length = self::u16($bytes, $i + 2);
            if ($marker === 0xDA || $length < 2) {
                break;
            }
            if ($marker === 0xE1 && substr($bytes, $i + 4, 6) === "Exif\0\0") {
                return self::tiffOrientation(substr($bytes, $i + 10, $length - 8));
            }
        }

        return 1;
    }

    private static function tiffOrientation(string $tiff): int
    {
        $little = str_starts_with($tiff, 'II');
        if (strlen($tiff) < 8 || (! $little && ! str_starts_with($tiff, 'MM'))) {
            return 1;
        }
        $at = unpack($little ? 'V' : 'N', $tiff, 4)[1];
        $short = fn (int $o): int => $o + 2 <= strlen($tiff) ? unpack($little ? 'v' : 'n', $tiff, $o)[1] : 0;
        for ($k = 0, $count = $short($at); $k < $count && $at + 14 + $k * 12 <= strlen($tiff); $k++) {
            if ($short($at + 2 + $k * 12) === 0x0112) {
                $value = $short($at + 10 + $k * 12);

                return $value >= 1 && $value <= 8 ? $value : 1;
            }
        }

        return 1;
    }

    private static function jpeg(string $b): ?string
    {
        $out = "\xFF\xD8";
        $orientation = self::orientation($b);
        if ($orientation > 1) { // the one thing a browser needs from the camera data
            $tiff = "MM\0\x2A\0\0\0\x08\0\x01\x01\x12\0\x03\0\0\0\x01\0".chr($orientation)."\0\0\0\0\0\0";
            $out .= "\xFF\xE1".pack('n', strlen($tiff) + 8)."Exif\0\0".$tiff;
        }
        $n = strlen($b);
        for ($i = 2; $i + 2 <= $n;) {
            if ($b[$i] !== "\xFF") {
                return null;
            }
            $marker = ord($b[$i + 1]);
            if ($marker === 0xFF) {
                $i++;

                continue;
            }
            if ($marker === 0xD9) {
                return $out."\xFF\xD9"; // what stands behind the end is not part of the picture
            }
            if ($i + 4 > $n || ($length = self::u16($b, $i + 2)) < 2 || $i + 2 + $length > $n) {
                return null;
            }
            $end = $i + 2 + $length;
            $data = substr($b, $i + 4, 12);
            // JFIF, the colour profile and Adobe's colour marker stay; the other APP parts and comments go.
            $app = $marker >= 0xE0 && $marker <= 0xEF;
            $keep = $app ? in_array($marker, [0xE0, 0xEE], true) || ($marker === 0xE2 && $data === "ICC_PROFILE\0") : $marker !== 0xFE;
            if ($keep) {
                $out .= substr($b, $i, $end - $i);
            }
            $i = $end;
            if ($marker === 0xDA) { // the pixels: up to the next marker that is not part of them
                if (! preg_match('/\xFF[^\x00\xD0-\xD7\xFF]/', $b, $m, PREG_OFFSET_CAPTURE, $i)) {
                    return $out.substr($b, $i)."\xFF\xD9"; // cut off while uploading: browsers show what there is
                }
                $out .= substr($b, $i, $m[0][1] - $i);
                $i = $m[0][1];
            }
        }

        return null;
    }

    private static function png(string $b): ?string
    {
        $out = substr($b, 0, 8);
        for ($i = 8, $n = strlen($b); $i + 12 <= $n; $i = $end) {
            $end = $i + 12 + unpack('N', $b, $i)[1];
            if ($end > $n) {
                return null;
            }
            $type = substr($b, $i + 4, 4);
            if (in_array($type, self::PNG_KEEP, true)) {
                $out .= substr($b, $i, $end - $i);
            }
            if ($type === 'IEND') {
                return $out;
            }
        }

        return null;
    }

    private static function webp(string $b): ?string
    {
        $out = '';
        $n = min(strlen($b), 8 + unpack('V', $b, 4)[1]);
        for ($i = 12; $i + 8 <= $n; $i = $end) {
            $size = unpack('V', $b, $i + 4)[1];
            $end = $i + 8 + $size + $size % 2;
            if ($i + 8 + $size > $n) {
                return null;
            }
            $type = substr($b, $i, 4);
            $chunk = str_pad(substr($b, $i, $end - $i), 8 + $size + $size % 2, "\0");
            if ($type === 'VP8X' && $size >= 1) {
                $chunk[8] = chr(ord($chunk[8]) & ~0x0C); // "has EXIF" and "has XMP"
            }
            if (in_array($type, ['VP8 ', 'VP8L', 'VP8X', 'ALPH', 'ANIM', 'ANMF', 'ICCP'], true)) {
                $out .= $chunk;
            }
        }

        return $out === '' ? null : 'RIFF'.pack('V', strlen($out) + 4).'WEBP'.$out;
    }

    private static function gif(string $b): ?string
    {
        $n = strlen($b);
        if ($n < 14) {
            return null;
        }
        $table = fn (int $flags): int => $flags & 0x80 ? 3 * (2 << ($flags & 7)) : 0;
        $blocks = function (int $i) use ($b, $n): ?int { // past a row of sub-blocks
            while ($i < $n && $b[$i] !== "\0") {
                $i += 1 + ord($b[$i]);
            }

            return $i < $n ? $i + 1 : null;
        };
        $i = 13 + $table(ord($b[10]));
        $out = substr($b, 0, $i);
        while ($i < $n) {
            if ($b[$i] === ';') {
                return $out.';';
            }
            $keep = true;
            if ($b[$i] === '!' && $i + 2 < $n) {
                $label = ord($b[$i + 1]);
                // timing and text on the picture stay, and how often it repeats; comments and XMP go
                $keep = in_array($label, [0xF9, 0x01], true) || ($label === 0xFF && in_array(substr($b, $i + 3, 11), ['NETSCAPE2.0', 'ANIMEXTS1.0'], true));
                $end = $blocks($i + 2);
            } elseif ($b[$i] === ',' && $i + 10 < $n) {
                $end = $blocks($i + 11 + $table(ord($b[$i + 9])));
            } else {
                return null;
            }
            if ($end === null) {
                return null;
            }
            if ($keep) {
                $out .= substr($b, $i, $end - $i);
            }
            $i = $end;
        }

        return $out.';'; // no end sign: browsers show it, so it is kept, with one
    }

    private static function u16(string $b, int $at): int
    {
        return $at + 2 <= strlen($b) ? unpack('n', $b, $at)[1] : 0;
    }
}
