<?php

namespace Hop\Bio\Support;

use App\Models\User;
use Hop\Bio\Models\BioLink;
use Hop\Bio\Models\BioPage;
use Hop\Bio\Models\BioRevision;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

/**
 * Files uploaded for bio pages (avatars, backgrounds, thumbnails, icons, QR logos, audio, PDF).
 * Duplicated pages share files and versions of a page name theirs, so a file is only deleted once nothing names it.
 *
 * A picture is named in many forms: a path (avatars/a.webp), /storage/avatars/a.webp, a full address with or without
 * a query, or inside JSON, where the slash is written \/. Every text column is read, and a doubtful case counts as used.
 */
class BioUploads
{
    public const DIRS = ['avatars', 'bio-images', 'bio-thumbnails', 'bio-icons', 'qr-logos', 'bio-audio', 'bio-files'];

    /** Where a page, a block or a version can name a file. */
    public const TABLES = ['bio_pages', 'bio_links', 'bio_revisions'];

    /** The only names that are ever deleted: the ones BioHop gives its own uploads. */
    private const PATH = '#^(avatars|bio-images|bio-thumbnails|bio-icons|qr-logos|bio-audio|bio-files)/[A-Za-z0-9][A-Za-z0-9._-]{0,150}$#D';

    /**
     * Every upload this page uses: its own pictures, those of its blocks, and those of the versions it can be brought
     * back to. Paths on the public disk (avatars/abc.webp), each once. Give it a page read with all its columns.
     *
     * @return list<string>
     */
    public static function ofPage(BioPage $bioPage): array
    {
        $files = self::named($bioPage->getAttributes());
        foreach ($bioPage->links()->get() as $link) {
            array_push($files, ...self::ofLink($link));
        }
        foreach ($bioPage->revisions()->select(['id', 'snapshot'])->lazyById(10) as $revision) {
            array_push($files, ...self::ofRevision($revision));
        }

        return array_values(array_unique($files));
    }

    /** @return list<string> */
    public static function ofLink(BioLink $link): array
    {
        return self::named($link->getAttributes());
    }

    /** @return list<string> */
    public static function ofRevision(BioRevision $revision): array
    {
        return self::named($revision->snapshot);
    }

    /** @return list<string> */
    public static function ofUser(User $user): array
    {
        return $user->bioPages()->get()->flatMap(fn (BioPage $page) => self::ofPage($page))->unique()->values()->all();
    }

    /**
     * Every upload named in a value: a path, an address, HTML, JSON text or an array of those. A name that can be read
     * in two ways (an encoded address, a comma after it) is given in both, so a file in use is never left out.
     *
     * @return list<string>
     */
    public static function named(mixed $value): array
    {
        if (is_array($value)) {
            return array_values(array_unique(array_merge([], ...array_map(self::named(...), array_values($value)))));
        }
        if (! is_string($value) || $value === '') {
            return [];
        }
        if (in_array($value[0], ['{', '[', '"'], true) && ($data = json_decode($value, true)) !== null && $data !== $value) {
            return self::named($data);
        }
        $dirs = implode('|', self::DIRS);
        $out = [];
        $text = str_replace('\\/', '/', $value);
        foreach (array_unique([$text, rawurldecode($text), html_entity_decode($text, ENT_QUOTES | ENT_HTML5)]) as $t) {
            // the whole value is one path or address: the name may hold spaces and brackets
            if (preg_match('#^(?:[^\s"\'<>]*/)?('.$dirs.')/([^/?\#"<>]+)(?:[?\#].*)?$#sD', trim($t), $m)) {
                $out[] = $m[1].'/'.$m[2];
            }
            preg_match_all('#(?<![A-Za-z0-9_-])('.$dirs.')/([^/?\#"\'<>\\\\\s()&]+)#', $t, $all, PREG_SET_ORDER);
            foreach ($all as $m) {
                array_push($out, $m[1].'/'.$m[2], $m[1].'/'.rtrim($m[2], '.,;:!'));
            }
        }

        return array_values(array_unique($out));
    }

    /** Whether any page, block or version names this file, on whatever account and in whatever form. */
    public static function isUsed(string $path): bool
    {
        // Without the folder: JSON writes its slash \/ (which ends in / too) and an encoded address %2F. "_" also matches
        // any character in LIKE, which can only keep a file, never delete one.
        $name = basename($path);
        foreach (self::TABLES as $table) {
            $columns = self::textColumns($table);
            if ($columns !== [] && DB::table($table)->where(fn ($q) => $q->whereAny($columns, 'like', '%/'.$name.'%')->orWhereAny($columns, 'like', '%2F'.$name.'%'))->exists()) {
                return true;
            }
        }

        return false;
    }

    /** @return list<string> the columns of a table that can hold a file's name (JSON is longtext on MariaDB, text on SQLite) */
    public static function textColumns(string $table): array
    {
        return array_values(array_map(fn (array $c) => $c['name'], array_filter(
            Schema::getColumns($table),
            fn (array $c) => (bool) preg_match('/char|text|json/i', (string) $c['type_name']),
        )));
    }

    /** Delete each upload that no page, block or version names any more. */
    public static function deleteUnused(iterable $paths): void
    {
        foreach ($paths as $path) {
            self::deleteIfUnused($path);
        }
    }

    /** Whether this is a path BioHop could have given: named() also finds what people typed, such as avatars/.. */
    public static function isPath(string $path): bool
    {
        return (bool) preg_match(self::PATH, $path);
    }

    public static function deleteIfUnused(?string $path): void
    {
        $path = preg_replace('#^/?storage/#', '', trim((string) $path));
        if (self::isPath($path) && ! self::isUsed($path)) {
            Storage::disk('public')->delete($path);
            UploadLedger::forget($path);
        }
    }
}
