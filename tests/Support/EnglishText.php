<?php

namespace Tests\Support;

/**
 * Finds English words a person can read that do not go through a translation: text and labels in Blade templates,
 * words in the Alpine expressions of those templates, strings in the scripts, and messages the controllers send.
 *
 * It reads the source, so it cannot know everything: a string that is no text for people (a CSS class, a key, an event
 * name) is told apart by its shape and place, and what is left over is listed in ALLOWED.
 */
class EnglishText
{
    /** Names and signs that are the same in every language, or examples of what to type. */
    private const SAME_EVERYWHERE = '/^(?:(?:BioHop|LinkHop|PixelHop|HOP ID|HOP|HEL\.ink|hel\.ink|NoteHop|PayHop|FileHop|Linktree|Google|Google Analytics(?: 4)?|Google Tag Manager|Facebook(?: Pixel)?|Meta(?: Pixel)?|TikTok(?: Pixel)?|WhatsApp|Telegram|Instagram|X|YouTube(?: Music)?|Vimeo|Spotify|SoundCloud|Apple(?: Music)?|App Store|Google Play|PayPal|Android|iOS|iPhone|iPad|Windows|macOS|Linux|Mac|GitHub|CSS|HTML|CSV|URL|SVG|PNG|JPG|JPEG|WebP|GIF|PDF|QR|SEO|UTM|vCard|RSS|PIN|FAQ|OK|px|KB|MB|GB|ms|kg|USD|IDR|EUR|UTC|ID|H1|H2|H3|MP3|M4A|OGG|WAV|DM|Ko-fi|Open Graph|Favicon|Email|Blog|Cloudflare Turnstile|b|s|h|x|v)[\s,.:;\/·|()+&*×–—-]*)+$/u';

    private const ATTRIBUTES = ['placeholder', 'title', 'aria-label', 'alt', 'aria-description', 'aria-roledescription', 'aria-valuetext', 'data-tip', 'data-label', 'data-confirm', 'data-message', 'label', 'ok', 'message', 'subtitle'];

    /** @return list<array{line: int, offset: int, length: int, kind: string, text: string}> */
    public static function inBlade(string $source): array
    {
        $found = [];
        $keep = fn (string $s, string $c = ' ') => preg_replace('/[^\n]/', $c, $s);
        // Comments and PHP: the strings of @php blocks are looked at by inPhp, the scripts by inScript.
        $src = preg_replace_callback('/\{\{--.*?--\}\}|<!--.*?-->|@verbatim|@endverbatim/s', fn ($m) => $keep($m[0]), $source);
        $src = preg_replace_callback('/@php\b(?!\s*\().*?@endphp|<\?php.*?\?>/s', function ($m) use ($keep) {
            return $keep($m[0], "\x02");
        }, $src);
        $src = preg_replace_callback('/<style\b.*?<\/style>/s', fn ($m) => $keep($m[0], "\x02"), $src);
        $src = preg_replace_callback('/(<script\b[^>]*>)(.*?)(<\/script>)/s', function ($m) use (&$found, $source, $keep) {
            if (! preg_match('/type="(?!module|text\/javascript)/', $m[1][0])) {
                foreach (self::inScript(self::maskBlade($m[2][0], $keep)) as $f) {
                    $f['offset'] += $m[2][1];
                    $found[] = $f + ['line' => 0];
                }
            }

            return $keep($m[0][0], "\x02");
        }, $src, -1, $n, PREG_OFFSET_CAPTURE);
        // {{ … }}: strings a person reads must be inside __(); the rest is a value.
        $src = preg_replace_callback('/\{\{(.*?)\}\}|\{!!(.*?)!!\}/s', function ($m) use (&$found) {
            foreach (self::phpWords($m[0][0]) as [$at, $text]) {
                $found[] = ['offset' => $m[0][1] + $at, 'length' => strlen($text), 'kind' => 'echo', 'text' => $text];
            }

            return preg_replace('/[^\n]/', "\x01", $m[0][0]);
        }, $src, -1, $n, PREG_OFFSET_CAPTURE);
        $src = self::maskDirectives($src);

        $i = 0;
        $len = strlen($src);
        while ($i < $len) {
            $lt = self::tagStart($src, $i);
            $end = $lt ?? $len;
            // text between two tags, cut at directives
            foreach (preg_split('/\x02+/', substr($src, $i, $end - $i), -1, PREG_SPLIT_OFFSET_CAPTURE) as [$piece, $at]) {
                $trimmed = trim($piece);
                if ($trimmed !== '' && self::reads($trimmed)) {
                    $o = $i + $at + strpos($piece, $trimmed);
                    $found[] = ['offset' => $o, 'length' => strlen($trimmed), 'kind' => 'text', 'text' => substr($source, $o, strlen($trimmed))];
                }
            }
            if ($lt === null) {
                break;
            }
            $i = self::tag($src, $source, $lt, $found);
        }
        usort($found, fn ($a, $b) => $a['offset'] <=> $b['offset']);

        return array_map(fn ($f) => ['line' => substr_count($source, "\n", 0, $f['offset']) + 1] + $f, $found);
    }

    /** @return list<array{offset: int, length: int, kind: string, text: string}> */
    public static function inScript(string $js, bool $expression = false): array
    {
        $found = [];
        foreach (self::jsStrings($js) as $s) {
            $before = rtrim(substr($js, max(0, $s['offset'] - 81), min(80, max(0, $s['offset'] - 1))));
            $after = ltrim(substr($js, $s['offset'] + $s['length'] + 1, 12));
            $isKey = preg_match('/[{,]$/', $before) && str_starts_with($after, ':');
            $isCompared = preg_match('/(?:===?|!==?|\bcase|\bin)$/', $before) || preg_match('/^[!=]==?/', $after);
            // an argument of something that takes a name, not a sentence; the search words of the block list
            $isName = preg_match('/(?:(?<![\w$])\$?tr|__|console\.\w+|querySelector(?:All)?|closest|matches|getElementById|addEventListener|removeEventListener|dispatchEvent|CustomEvent|from|import|classList\.\w+|getAttribute|includes|startsWith|endsWith|indexOf|split|join|createElement|execCommand|RegExp|fetch|URL|test)\(?$/', $before)
                || preg_match("/(?:'(?:add|quick|divider)',|\bkeys:|\brel\w*(?: =|:)|font\w*:|'(?:Accept|Content-Type)':)$/", $before);
            if ($isKey || $isCompared || $isName) {
                continue;
            }
            if (self::prose($s['text'])) {
                $found[] = ['kind' => 'script'] + $s;
            }
        }

        return $found;
    }

    /** Messages in PHP code: any string that reads as a sentence and is not inside __(). */
    public static function inPhp(string $php): array
    {
        $found = [];
        foreach (self::phpWords($php, true) as [$at, $text]) {
            $found[] = ['line' => substr_count($php, "\n", 0, $at) + 1, 'offset' => $at, 'length' => strlen($text), 'kind' => 'php', 'text' => $text];
        }

        return $found;
    }

    /** The sentences of every tr('…') in a script or $tr('…') in a template. */
    public static function scriptKeys(string $js): array
    {
        $keys = [];
        foreach (self::jsStrings($js) as $s) {
            if (preg_match('/(?<![\w.])\$?tr\(\s*[\'"]$/', substr($js, max(0, $s['offset'] - 12), min(12, $s['offset'])))) {
                $keys[] = $s['text'];
            }
        }

        return $keys;
    }

    /** Every sentence the scripts and the Alpine expressions of the templates show, sorted. */
    public static function allScriptKeys(string $root): array
    {
        $keys = [];
        foreach (glob($root.'/resources/js/*.js') as $file) {
            array_push($keys, ...self::scriptKeys(file_get_contents($file)));
        }
        foreach (self::files($root, ['resources/views', 'packages/bio/resources/views'], '.blade.php') as $file) {
            // each attribute on its own: a quote in the text of a page is no string
            preg_match_all('/(?:[@:]|x-)[\w:.@-]*="([^"]*\$tr\([^"]*)"/', file_get_contents($file), $m);
            foreach ($m[1] as $expression) {
                array_push($keys, ...self::scriptKeys(html_entity_decode($expression)));
            }
        }
        $keys = array_values(array_unique($keys));
        sort($keys);

        return $keys;
    }

    /** @return list<string> */
    public static function files(string $root, array $folders, string $suffix): array
    {
        $files = [];
        foreach ($folders as $folder) {
            foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root.'/'.$folder, \FilesystemIterator::SKIP_DOTS)) as $file) {
                if (str_ends_with((string) $file, $suffix)) {
                    $files[] = (string) $file;
                }
            }
        }
        sort($files);

        return $files;
    }

    /** Every literal __('…') of the templates and the code. */
    public static function allTranslationKeys(string $root): array
    {
        $keys = [];
        foreach (self::files($root, ['app', 'packages/bio/src', 'resources/views', 'packages/bio/resources/views'], '.php') as $file) {
            $code = file_get_contents($file);
            // {{ __('…') }}, @js(__('…')) and PHP alike: the first argument, when it is one plain string
            preg_match_all('/(?<![\w$>])__\(\s*(\'(?:[^\'\\\\]|\\\\.)*\'|"(?:[^"\\\\$]|\\\\.)*")\s*[,)]/', $code, $m);
            foreach ($m[1] as $literal) {
                $text = $literal[0] === "'" ? str_replace(["\\'", '\\\\'], ["'", '\\'], substr($literal, 1, -1)) : stripcslashes(substr($literal, 1, -1));
                $keys[$text] ??= str_replace($root.'/', '', $file);
            }
        }

        return $keys;
    }

    private static function phpWords(string $code, bool $file = false): array
    {
        $out = [];
        $prefix = $file ? '' : '<?php ';
        $offset = 0;
        $tokens = \PhpToken::tokenize($prefix.($file ? $code : preg_replace('/^(\{\{|\{!!)|(\}\}|!!\})$/', '  ', $code)));
        $shift = strlen($prefix) ;
        $drop = 0;
        if (! $file && preg_match('/^\{!!/', $code)) {
            $drop = 1; // {!! is one longer than the two blanks that replace it
        }
        $depth = 0;
        $in = [];
        $last = '';
        foreach ($tokens as $token) {
            if ($token->text === '(') {
                $depth++;
                if (in_array($last, ['__', 'trans_choice', 'trans', 'config', 'route', 'public_path', 'asset', 'str_replace', 'preg_match', 'request', 'old', 'session', 'date', 'format', 'data_get', 'info', 'warning', 'error', 'warn', 'line', 'report', 'env', 'js', 'where', 'pluck'], true)) {
                    $in[] = $depth;
                }
            } elseif ($token->text === ')') {
                if ($in && end($in) === $depth) {
                    array_pop($in);
                }
                $depth--;
            } elseif ($token->is(T_CONSTANT_ENCAPSED_STRING) && ! $in) {
                $text = substr($token->text, 1, -1);
                if ($file ? preg_match('/^[A-Z][a-z’\']*(?: [\w’\'",:-]+)+|^[A-Z][a-z]+(?: [a-z]+)+/', $text) && self::prose($text) : self::prose($text)) {
                    $out[] = [$token->pos - $shift + $drop + 1, $text];
                }
            }
            if (! $token->is([T_WHITESPACE, T_COMMENT])) {
                $last = $token->text;
            }
        }

        return $out;
    }

    /** Text of a template: it has letters, and it is not only names and signs. */
    private static function reads(string $text): bool
    {
        $plain = trim(html_entity_decode(preg_replace('/[\x01\s]+/', ' ', $text)));

        return preg_match('/\p{L}{2,}/u', $plain) && ! preg_match('~^(?:https?://\S*|[\w.+-]+@[\w.-]+|#[0-9a-fA-F]{3,8}|@[\w.]+|[\w.-]+\.(?:com|ink|me|example|test)(?:/\S*)?)$~', $plain) && ! preg_match(self::SAME_EVERYWHERE, $plain);
    }

    /** A string of a script that reads as text: a capital and small letters, or several plain words. */
    private static function prose(string $text): bool
    {
        $t = trim($text);
        if (! self::reads($t) || preg_match('/[{}<>=_$]|\b(?:flex|px|bg|rounded|text|border|hover|dark):?-|^[a-z-]+(?: [a-z]+(?:-[a-z0-9]+)+)+|^[\w-]+\/[\w-]+$|^(?:M|m)[\d.]|^\.|^#|^\[|;$/', $t) || preg_match('/(?:\\\\u|translate|scale|rotate|gradient|rgba?|cubic-bezier|px |max-age|no-store)\(?/', $t)) {
            return false;
        }

        return (bool) preg_match('/^(?:[“"(+]\s*)?\p{Lu}\p{Ll}+|\p{L}{2,} \p{L}{2,}|^ ?\p{Ll}{3,} $|^ \p{Ll}{2,}/u', $text);
    }

    /** All string and template literals of a script, comments and regular expressions left out. */
    private static function jsStrings(string $js): array
    {
        $out = [];
        $n = strlen($js);
        $prev = '';
        $braces = []; // where a ${ of a template literal opened
        $template = function (int $i) use (&$out, $js, $n, &$braces): int {
            $start = $i;
            while ($i < $n) {
                if ($js[$i] === '\\') {
                    $i += 2;

                    continue;
                }
                if ($js[$i] === '`') {
                    if ($i > $start) {
                        $out[] = ['offset' => $start, 'length' => $i - $start, 'text' => substr($js, $start, $i - $start)];
                    }

                    return $i + 1;
                }
                if ($js[$i] === '$' && ($js[$i + 1] ?? '') === '{') {
                    if ($i > $start) {
                        $out[] = ['offset' => $start, 'length' => $i - $start, 'text' => substr($js, $start, $i - $start)];
                    }
                    $braces[] = 0;

                    return $i + 2;
                }
                $i++;
            }

            return $i;
        };
        for ($i = 0; $i < $n;) {
            $c = $js[$i];
            $d = $js[$i + 1] ?? '';
            if ($c === '/' && $d === '/') {
                $i = strpos($js, "\n", $i) ?: $n;

                continue;
            }
            if ($c === '/' && $d === '*') {
                $i = (strpos($js, '*/', $i) ?: $n) + 2;

                continue;
            }
            if ($c === '/' && ($prev === '' || str_contains('(,=:[!&|?{};+-~%', $prev) || preg_match('/\breturn\s*$/', substr($js, max(0, $i - 10), min(10, $i))))) {
                $class = false;
                for ($i++; $i < $n && ($js[$i] !== '/' || $class) && $js[$i] !== "\n"; $i++) {
                    if ($js[$i] === '\\') {
                        $i++;
                    } elseif ($js[$i] === '[') {
                        $class = true;
                    } elseif ($js[$i] === ']') {
                        $class = false;
                    }
                }
                $i++;
                $prev = 'x';

                continue;
            }
            if ($c === "'" || $c === '"') {
                for ($j = $i + 1; $j < $n && $js[$j] !== $c && $js[$j] !== "\n"; $j++) {
                    if ($js[$j] === '\\') {
                        $j++;
                    }
                }
                $out[] = ['offset' => $i + 1, 'length' => $j - $i - 1, 'text' => stripslashes(substr($js, $i + 1, $j - $i - 1))];
                $i = $j + 1;
                $prev = 'x';

                continue;
            }
            if ($c === '`') {
                $i = $template($i + 1);
                $prev = 'x';

                continue;
            }
            if ($braces && $c === '{') {
                $braces[count($braces) - 1]++;
            } elseif ($braces && $c === '}') {
                if (end($braces) === 0) {
                    array_pop($braces);
                    $i = $template($i + 1);
                    $prev = 'x';

                    continue;
                }
                $braces[count($braces) - 1]--;
            }
            if (! ctype_space($c)) {
                $prev = $c;
            }
            $i++;
        }

        return $out;
    }

    private static function maskBlade(string $s, \Closure $keep): string
    {
        return self::maskDirectives(preg_replace_callback('/\{\{.*?\}\}|\{!!.*?!!\}/s', fn ($m) => preg_replace('/[^\n]/', "\x01", $m[0]), $s));
    }

    /** @if (…), @foreach (…), @include(…), @js(…) and the like, with their brackets. */
    private static function maskDirectives(string $src): string
    {
        $out = $src;
        preg_match_all('/(?<![\w@.])@([a-zA-Z]+)(\s*\()?/', $src, $all, PREG_OFFSET_CAPTURE | PREG_SET_ORDER);
        $until = 0;
        foreach ($all as $m) {
            $at = $m[0][1];
            if ($at < $until || ! preg_match('/^(?:if|elseif|else|endif|unless|endunless|isset|endisset|empty|endempty|auth|endauth|guest|endguest|foreach|endforeach|forelse|endforelse|for|endfor|while|endwhile|switch|case|break|default|endswitch|include\w*|js|json|class|style|checked|selected|disabled|readonly|required|csrf|method|vite|extends|section|endsection|yield|push|endpush|stack|once|endonce|error|enderror|props|aware|php|lang|session|endsession|production|endproduction|env|endenv|continue|show|parent|slot|endslot|component|endcomponent)$/', $m[1][0])) {
                continue;
            }
            $end = $at + strlen($m[1][0]) + 1;
            if (isset($m[2]) && $m[2][1] >= 0) {
                $end = $m[2][1] + strlen($m[2][0]);
                $depth = 1;
                $quote = '';
                for (; $end < strlen($src) && $depth > 0; $end++) {
                    $c = $src[$end];
                    if ($quote !== '') {
                        if ($c === '\\') {
                            $end++;
                        } elseif ($c === $quote) {
                            $quote = '';
                        }
                    } elseif ($c === "'" || $c === '"') {
                        $quote = $c;
                    } elseif ($c === '(') {
                        $depth++;
                    } elseif ($c === ')') {
                        $depth--;
                    }
                }
            }
            $sign = in_array($m[1][0], ['js', 'json'], true) ? "\x01" : "\x02";
            $out = substr_replace($out, preg_replace('/[^\n]/', $sign, substr($src, $at, $end - $at)), $at, $end - $at);
            $until = $end;
        }

        return $out;
    }

    private static function tagStart(string $src, int $from): ?int
    {
        return preg_match('~<(?=[/a-zA-Z!])~', $src, $m, PREG_OFFSET_CAPTURE, $from) ? $m[0][1] : null;
    }

    /** Reads one tag and its attributes; returns where it ends. */
    private static function tag(string $src, string $source, int $i, array &$found): int
    {
        $n = strlen($src);
        preg_match('~\G<[/!]?([\w:.-]*)~', $src, $m, 0, $i);
        $name = strtolower($m[1]);
        $i += strlen($m[0]);
        while ($i < $n) {
            if (preg_match('~\G[\s\x01\x02/]+~', $src, $m, 0, $i)) {
                $i += strlen($m[0]);

                continue;
            }
            if ($src[$i] === '>') {
                return $i + 1;
            }
            if (! preg_match('~\G([^\s=>"\'\x02/]+)(\s*=\s*)?~', $src, $m, 0, $i)) {
                $i++;

                continue;
            }
            $i += strlen($m[0]);
            if (! isset($m[2])) {
                continue;
            }
            $quote = $src[$i] ?? '';
            if ($quote !== '"' && $quote !== "'") {
                $i += strcspn($src, " \t\n>", $i);

                continue;
            }
            $end = strpos($src, $quote, $i + 1);
            if ($end === false) {
                return $n;
            }
            $value = substr($src, $i + 1, $end - $i - 1);
            self::attribute($name, strtolower($m[1]), $value, substr($source, $i + 1, $end - $i - 1), $i + 1, $found);
            $i = $end + 1;
        }

        return $n;
    }

    private static function attribute(string $tag, string $name, string $value, string $original, int $at, array &$found): void
    {
        if (preg_match('/^(?:x-|:|@)/', $name)) {
            if (preg_match('/^x[-:]/', $tag) && $name[0] === ':') { // a component's attribute is PHP
                foreach (self::phpWords('{{'.$original.'}}') as [$o, $text]) {
                    $found[] = ['offset' => $at + $o - 2, 'length' => strlen($text), 'kind' => 'echo', 'text' => $text];
                }

                return;
            }
            if (preg_match('/^(?::class|:style|x-bind:class|x-bind:style|x-ref|x-transition.*|:key|x-model.*|:for|:id|:d|:href|:src|x-teleport)$/', $name)) {
                return;
            }
            foreach (self::inScript(html_entity_decode($value) === $value ? $value : str_replace(['&quot;', '&amp;', '&#39;'], ['"     ', '&    ', "'    "], $value), true) as $f) {
                $found[] = ['offset' => $at + $f['offset'], 'length' => $f['length'], 'kind' => 'alpine', 'text' => $f['text']];
            }

            return;
        }
        if ((in_array($name, self::ATTRIBUTES, true) || $name === 'value' && in_array($tag, ['input'], true) && preg_match('/^[A-Z][a-z]+ /', $value)) && self::reads($value) && ! ($name === 'label' && $tag === 'track')) {
            foreach (preg_split('/\x02+/', $value, -1, PREG_SPLIT_OFFSET_CAPTURE) as [$piece, $o]) {
                $t = trim($piece);
                if ($t !== '' && self::reads($t)) {
                    $o += strpos($piece, $t);
                    $found[] = ['offset' => $at + $o, 'length' => strlen($t), 'kind' => 'attribute', 'text' => substr($original, $o, strlen($t))];
                }
            }
        }
    }
}
