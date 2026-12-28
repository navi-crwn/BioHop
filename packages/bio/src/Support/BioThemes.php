<?php

namespace Hop\Bio\Support;

class BioThemes
{
    /**
     * Theme cards for the editor, with the same colours the preview and public page use.
     */
    public static function picker(): array
    {
        $all = config('bio-themes.starters') + config('bio-themes.presets');

        return collect(config('bio-themes.picker'))
            ->filter(fn ($id) => isset($all[$id]))
            ->mapWithKeys(fn ($id) => [$id => ['name' => $id === 'default' ? __('Default') : $all[$id]['name']] + $all[$id]])
            ->all();
    }

    /** What a page without a theme and without colours of its own looks like. */
    public static function plain(): array
    {
        $d = config('bio-themes.defaults');

        return ['background' => 'linear-gradient(135deg, #f0f9ff 0%, #e0f2fe 100%)', 'text' => $d['title'], 'bio' => $d['bio'], 'link_bg' => $d['link_bg'], 'link_text' => $d['link_text']];
    }

    /**
     * Boxes that hold the page's own text (text, questions, contact card, note, map): light glass under dark letters,
     * dark glass under light ones, so they can be read on every theme and on colours people chose themselves.
     * $glass is the dark glass of the theme itself (its button colour). The editor preview has the same rule in boxColors().
     *
     * @return array{bg: string, border: string, header: string, soft: string, item: string, open: string}
     */
    public static function boxes(string $textColor, bool $darkTheme, ?string $glass = null): array
    {
        if (self::isLight($textColor)) {
            $glass = $darkTheme ? 'rgba(255, 255, 255, 0.08)' : ($glass ?? 'rgba(15, 23, 42, 0.45)');

            return ['bg' => $glass, 'border' => 'rgba(255, 255, 255, 0.15)', 'header' => 'rgba(255, 255, 255, 0.05)', 'soft' => $darkTheme ? 'rgba(0, 0, 0, 0.05)' : $glass, 'item' => 'rgba(255, 255, 255, 0.08)', 'open' => 'rgba(255, 255, 255, 0.05)'];
        }

        return ['bg' => 'rgba(255, 255, 255, 0.7)', 'border' => 'rgba(0, 0, 0, 0.1)', 'header' => 'rgba(241, 245, 249, 0.5)', 'soft' => 'rgba(0, 0, 0, 0.05)', 'item' => 'rgba(255, 255, 255, 0.5)', 'open' => 'rgba(99, 102, 241, 0.1)'];
    }

    /** The countdown's ground: the button colour, a step further away from its letters at the end. */
    public static function countdown(string $background, string $textColor): string
    {
        return "linear-gradient(135deg, {$background}, color-mix(in srgb, {$background} 88%, ".(self::isLight($textColor) ? 'black' : 'white').'))';
    }

    /** Whether a colour is nearer to white than to black. A name or a form it does not know counts as light. */
    public static function isLight(?string $color): bool
    {
        $color = strtolower(trim((string) $color));
        if ($color === '' || $color === 'black') {
            return false;
        }
        if (preg_match('/^rgba?\s*\(\s*(\d+)\s*,\s*(\d+)\s*,\s*(\d+)/', $color, $m)) {
            [$r, $g, $b] = [(int) $m[1], (int) $m[2], (int) $m[3]];
        } elseif (preg_match('/^#?([a-f0-9]{3}|[a-f0-9]{6})$/', $color, $m)) {
            $hex = strlen($m[1]) === 3 ? preg_replace('/(.)/', '$1$1', $m[1]) : $m[1];
            [$r, $g, $b] = array_map('hexdec', str_split($hex, 2));
        } else {
            return true;
        }

        return (0.299 * $r + 0.587 * $g + 0.114 * $b) / 255 > 0.5;
    }
}
