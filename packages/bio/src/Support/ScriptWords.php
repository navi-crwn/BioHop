<?php

namespace Hop\Bio\Support;

/**
 * The sentences that scripts and Alpine expressions show, for the page to bring along in the member's language.
 * The list (resources/script-words.php of this package) is written by scripts/script-words.php from the tr('…') calls;
 * ScriptWordsTest says when it is out of date.
 */
class ScriptWords
{
    /** @return list<string> */
    public static function keys(): array
    {
        return require __DIR__.'/../../resources/script-words.php';
    }

    /** @return array<string, string> only what differs from the English text */
    public static function translated(): array
    {
        $words = [];
        foreach (self::keys() as $key) {
            $words[$key] = __($key);
        }

        return array_filter($words, fn ($text, $key) => $text !== $key, ARRAY_FILTER_USE_BOTH);
    }
}
