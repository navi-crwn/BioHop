<?php

namespace Hop\Bio\Support;

use App\Models\User;
use Hop\Bio\Models\BioLink;
use Hop\Bio\Models\BioPage;
use Hop\Bio\Models\BioRevision;
use Illuminate\Support\Facades\Storage;

/**
 * Files uploaded for bio pages (avatars, backgrounds, thumbnails, icons, QR logos).
 * Duplicated pages share files and versions of a page name theirs, so a file is only deleted once nothing refers to it.
 */
class BioUploads
{
    private const PATH = '#^(avatars|bio-images|bio-thumbnails|bio-icons|qr-logos|bio-audio|bio-files)/[A-Za-z0-9._-]+$#';

    /** The page's columns that can hold an upload, besides qr_settings. */
    private const PAGE_COLUMNS = ['avatar_url', 'background_image', 'background_value', 'cover_image', 'og_image', 'favicon'];

    /**
     * Every upload this page uses: its own pictures, those of its blocks, and those of the versions it can be brought
     * back to. Paths on the public disk (avatars/abc.webp), each once.
     *
     * @return list<string>
     */
    public static function ofPage(BioPage $bioPage): array
    {
        $files = self::inPage($bioPage->getAttributes(), $bioPage->qr_settings);
        foreach ($bioPage->links()->get(['thumbnail_url', 'custom_icon', 'content', 'settings']) as $link) {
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
        return self::inBlock($link->only(['thumbnail_url', 'custom_icon', 'content', 'settings']));
    }

    /** @return list<string> */
    public static function ofRevision(BioRevision $revision): array
    {
        $data = json_decode((string) $revision->snapshot, true) ?: [];
        $files = self::inPage((array) ($data['page'] ?? []));
        foreach ((array) ($data['blocks'] ?? []) as $block) {
            array_push($files, ...self::inBlock((array) $block));
        }

        return array_values(array_unique($files));
    }

    /** @return list<string> */
    private static function inPage(array $page, mixed $qr = null): array
    {
        return self::paths([...array_map(fn (string $column) => $page[$column] ?? null, self::PAGE_COLUMNS), $qr['image'] ?? null, $qr['logo_url'] ?? null]);
    }

    /** @return list<string> */
    private static function inBlock(array $block): array
    {
        $settings = $block['settings'] ?? null;
        $images = is_array($settings) ? (array) ($settings['images'] ?? []) : [];

        return self::paths([$block['thumbnail_url'] ?? null, $block['custom_icon'] ?? null, $block['content'] ?? null, ...array_map(fn ($i) => is_array($i) ? ($i['url'] ?? null) : null, $images)]);
    }

    /** @return list<string> the values that are uploads, as paths on the public disk */
    private static function paths(array $values): array
    {
        $paths = array_map(fn ($value) => is_string($value) ? preg_replace('#^/?storage/#', '', trim($value)) : '', $values);

        return array_values(array_filter($paths, fn (string $path) => (bool) preg_match(self::PATH, $path)));
    }

    /** @return array<int, string> */
    public static function ofUser(User $user): array
    {
        return $user->bioPages()->get()->flatMap(fn (BioPage $page) => self::ofPage($page))->all();
    }

    /** Delete each upload that no page or block refers to any more. */
    public static function deleteUnused(iterable $paths): void
    {
        foreach ($paths as $path) {
            self::deleteIfUnused($path);
        }
    }

    public static function deleteIfUnused(?string $path): void
    {
        $path = preg_replace('#^/?storage/#', '', trim((string) $path));
        if (! preg_match(self::PATH, $path)) {
            return;
        }
        // Folder left out: JSON columns write the slashes as \/, and the file name is random.
        $like = '%/'.basename($path).'%';
        $inUse = BioPage::whereAny([...self::PAGE_COLUMNS, 'qr_settings'], 'like', $like)->exists()
            || BioLink::where(fn ($q) => $q->where('thumbnail_url', 'like', $like)
                ->orWhere('custom_icon', 'like', $like)
                ->orWhere('settings', 'like', $like)
                ->orWhere('content', 'like', $like))->exists()
            // a version that can still be restored would come back with a broken picture
            || BioRevision::where('snapshot', 'like', $like)->exists();
        if (! $inUse) {
            Storage::disk('public')->delete($path);
        }
    }
}
