<?php

namespace Hop\Bio\Support;

/**
 * The "receive payment" block. The list of payment formats is resources/pay/formats.json, which
 * scripts/vendor-hop-pay.mjs builds from the vendored hop-pay module's own format list; nothing here names a format.
 *
 * Stored as settings.pay = { format, fields: {key: value}, amount, note, open_amount }. The payment details are the
 * page owner's own data, kept like any block setting and escaped on output. The QR payload is built in the visitor's
 * browser by hop-pay (resources/js/pay-shared.js); the server checks only the shape (format, field names, lengths,
 * control characters, required fields) and prints the details as text, so the page reads without scripts.
 */
class PayBlock
{
    /** @var array<string, array>|null */
    private static ?array $formats = null;

    /** @return array<string, array> format id => {name, group, confidence, country, currencies, payee, note, fields[]} */
    public static function formats(): array
    {
        return self::$formats ??= (array) json_decode((string) file_get_contents(resource_path('pay/formats.json')), true);
    }

    /** Messages the editor and the public page show for an error code of hop-pay (or "required", "other"). */
    public static function messages(): array
    {
        $generic = __('This does not look like a valid name, number or address for this method.');

        return [
            'required' => __('Fill in this field.'),
            'receiver_name_required' => __('Enter the payee name.'),
            'too_long' => __('This is too long.'),
            'hidden_characters' => __('The name contains hidden characters. Retype it.'),
            'bad_handle' => $generic, 'bad_address' => $generic, 'bad_account' => $generic, 'bad_bin' => $generic,
            'bad_bic' => $generic, 'bad_name' => $generic, 'bad_purpose' => $generic,
            'bad_iban' => __('This IBAN is not valid. Check the digits.'),
            'amount_format' => __('Use digits and one decimal separator, for example 12.50.'),
            'amount_separator' => __('Write the amount without a thousands separator and with at most two decimals, or none for currencies that have no cents. For example 50000 or 12.50.'),
            'amount_no_decimals' => __('This currency has no decimals. Write whole units only, for example 50000.'),
            'amount_not_positive' => __('The amount must be more than zero.'),
            'amount_too_large' => __('This amount is too large.'),
            'amount_too_small' => __('This amount is smaller than the currency\'s smallest unit.'),
            'sol_decimals' => __('Solana takes at most 9 decimals. Remove the extra digits.'),
            'bad_currency' => __('Choose a currency this method supports.'),
            'currency_required' => __('Choose a currency this method supports.'),
            'currency_unsupported' => __('Choose a currency this method supports.'),
            'unknown_format' => __('Choose a payment method.'),
            'other' => __('A code cannot be made from these details. Check the fields.'),
        ];
    }

    /** English label/hint => translated, for the editor form (the English strings are the language-file keys). */
    public static function labels(): array
    {
        $out = [];
        foreach (self::formats() as $def) {
            foreach ($def['fields'] as $f) {
                foreach (['label', 'hint'] as $k) {
                    if (isset($f[$k])) {
                        $out[$f[$k]] = __($f[$k]);
                    }
                }
            }
        }

        return $out;
    }

    /**
     * Checks the shape of a stored block and returns [cleaned value, errors by dotted field name].
     * Strict module validation (IBAN lengths, hidden characters) runs in the browser, in the editor
     * before saving and again before a code is drawn; a value that passes here but not there shows its text only.
     *
     * @return array{0: ?array, 1: array<string, string>}
     */
    public static function clean(mixed $pay): array
    {
        $formats = self::formats();
        if (! is_array($pay) || ! isset($formats[$pay['format'] ?? '']) || ! is_string($pay['format'])) {
            return [null, ['settings.pay.format' => __('Choose a payment method.')]];
        }
        $id = $pay['format'];
        $def = $formats[$id];
        $errors = [];
        $in = is_array($pay['fields'] ?? null) ? $pay['fields'] : [];
        $fields = [];
        foreach ($def['fields'] as $f) {
            $v = $in[$f['key']] ?? '';
            if (! is_scalar($v)) {
                $v = '';
            }
            $v = trim((string) $v);
            $name = 'settings.pay.fields.'.$f['key'];
            if (($f['kind'] ?? '') === 'currency') {
                $v = strtoupper($v) !== '' ? strtoupper($v) : (string) ($f['default'] ?? '');
                if (! in_array($v, $def['currencies'], true)) {
                    $errors[$name] = self::messages()['bad_currency'];
                }
            } elseif ($v === '' && empty($f['optional'])) {
                $errors[$name] = self::messages()['required'];
            } elseif (mb_strlen($v) > (int) $f['max']) {
                $errors[$name] = self::messages()['too_long'];
            } elseif (self::hasControl($v)) {
                $errors[$name] = self::messages()['hidden_characters'];
            } elseif ($v !== '' && isset($f['check']) && ! self::passes($v, $f['check'])) {
                $errors[$name] = ($f['check']['kind'] ?? '') === 'iban' ? self::messages()['bad_iban'] : self::messages()['bad_handle'];
            }
            if ($v !== '') {
                $fields[$f['key']] = $v;
            }
        }
        $amount = is_scalar($pay['amount'] ?? null) ? trim((string) $pay['amount']) : '';
        $problem = self::amountProblem($id, $fields['currency'] ?? $def['currencies'][0], $amount);
        if ($problem !== null) {
            $errors['settings.pay.amount'] = self::messages()[$problem];
        }
        $note = is_scalar($pay['note'] ?? null) ? trim((string) $pay['note']) : '';
        if (mb_strlen($note) > 140) {
            $errors['settings.pay.note'] = self::messages()['too_long'];
        } elseif (self::hasControl($note)) {
            $errors['settings.pay.note'] = self::messages()['hidden_characters'];
        }
        // a fixed amount and "let visitors type it" exclude each other
        $open = filter_var($pay['open_amount'] ?? false, FILTER_VALIDATE_BOOLEAN) && $amount === '';

        return [['format' => $id, 'fields' => $fields, 'amount' => $amount, 'note' => $def['note'] ? $note : '', 'open_amount' => $open], $errors];
    }

    /** Currencies without cents, as in hop-pay; the other ones this block offers have two decimals. */
    private const NO_DECIMALS = ['JPY', 'KRW', 'VND', 'CLP', 'ISK', 'UGX', 'XAF', 'XOF', 'XPF', 'PYG', 'RWF', 'KMF', 'DJF', 'GNF', 'VUV', 'IDR'];

    /**
     * Why an amount is refused, with the codes and rules of hop-pay (parseAmount and solAmount there), or null.
     * tests/Fixtures/pay-amounts.json is checked against both, so the two cannot drift apart.
     */
    public static function amountProblem(string $format, string $currency, string $amount): ?string
    {
        if ($amount === '') {
            return null;
        }
        if (! preg_match('/^[\d.,]+$/D', $amount)) {
            return 'amount_format';
        }
        if (preg_match_all('/[.,]/', $amount) > 1) {
            return 'amount_separator';
        }
        if (! preg_match('/^(\d+)(?:([.,])(\d+))?$/D', $amount, $m)) {
            return 'amount_format';
        }
        [$int, $separator, $fraction] = [$m[1], $m[2] ?? '', $m[3] ?? ''];
        // "1.000": one separator that may just as well split thousands; never when the first part starts with 0
        $grouped = strlen($fraction) === 3 && strlen($int) <= 3 && $int[0] !== '0';
        $positive = strpbrk($amount, '123456789') !== false;
        $digits = strlen(ltrim($int, '0'));
        if ($format === 'solana') {
            return match (true) {
                $separator === ',' && $grouped => 'amount_separator',
                ! $positive => 'amount_not_positive',
                strlen($fraction) > 9 => 'sol_decimals',
                $digits > 20 => 'amount_too_large',
                default => null,
            };
        }
        $decimals = in_array($currency, self::NO_DECIMALS, true) ? 0 : 2;
        if ($grouped) {
            return 'amount_separator';
        }
        if ($decimals === 0 && $fraction !== '') {
            return 'amount_no_decimals';
        }
        // the amount in its smallest unit, rounded half up; compared as text because it may not fit an integer
        $minor = ltrim($int.substr(str_pad($fraction, $decimals, '0'), 0, $decimals), '0');
        $up = strlen($fraction) > $decimals && $fraction[$decimals] >= '5';
        if ($minor === '' && ! $up) {
            return $positive ? 'amount_too_small' : 'amount_not_positive';
        }

        // a SEPA code holds at most 999999999.99; the other formats 13 digits
        $most = $format === 'epc' ? 11 : 13;

        return strlen($minor) > $most || ($up && $minor === str_repeat('9', $most)) ? 'amount_too_large' : null;
    }

    /**
     * The cheap checks of a field (resources/pay/fields.json "check"): the same shapes hop-pay enforces for it, so a
     * request that skips the editor cannot store details the module rejects. Not ported: the IBAN length table,
     * which stays with the module in the browser (a block it rejects there hides its detail rows).
     */
    private static function passes(string $v, array $check): bool
    {
        foreach ($check['strip'] ?? [] as $s) {
            $v = (string) preg_replace('~'.str_replace('~', '\~', $s['re']).'~'.($s['flags'] ?? ''), '', $v);
        }
        if (! empty($check['space'])) {
            $v = (string) preg_replace('/\s+/', '', $v);
        }
        if (! empty($check['upper'])) {
            $v = strtoupper($v);
        }
        $kind = $check['kind'] ?? '';
        if ($kind === 'iban') {
            return self::ibanOk($v);
        }
        if ($kind === 'base58-32') {
            return self::base58Length($v) === 32;
        }
        if ($kind === 'th-mobile') {
            $d = (string) preg_replace('/[\s().-]/', '', $v);
            if (str_starts_with($d, '+66')) {
                $d = substr($d, 3);
            } elseif (str_starts_with($d, '0066')) {
                $d = substr($d, 4);
            } elseif (str_starts_with($d, '66') && strlen($d) === 11) {
                $d = substr($d, 2);
            } elseif (str_starts_with($d, '0')) {
                $d = substr($d, 1);
            }

            return (bool) preg_match('/^[689][0-9]{8}$/', $d);
        }

        return isset($check['pattern']) ? (bool) preg_match('~'.str_replace('~', '\~', $check['pattern']).'~'.($check['flags'] ?? ''), $v) : true;
    }

    /** Structure and the mod-97 checksum of an IBAN (spaces and case ignored). */
    private static function ibanOk(string $raw): bool
    {
        $iban = strtoupper((string) preg_replace('/\s+/', '', $raw));
        if (! preg_match('/^[A-Z]{2}[0-9]{2}[A-Z0-9]{11,30}$/', $iban)) {
            return false;
        }
        $rem = 0;
        foreach (str_split(substr($iban, 4).substr($iban, 0, 4)) as $ch) {
            foreach (str_split(ctype_alpha($ch) ? (string) (ord($ch) - 55) : $ch) as $d) {
                $rem = ($rem * 10 + (int) $d) % 97;
            }
        }

        return $rem === 1;
    }

    /** Length in bytes of a base58 string (leading 1s count as zero bytes), or -1 when a character is not base58. */
    private static function base58Length(string $s): int
    {
        $alphabet = '123456789ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnopqrstuvwxyz';
        if ($s === '' || strspn($s, $alphabet) !== strlen($s)) {
            return -1;
        }
        $bytes = [];
        foreach (str_split($s) as $ch) {
            $carry = strpos($alphabet, $ch);
            foreach ($bytes as $i => $b) {
                $carry += $b * 58;
                $bytes[$i] = $carry & 0xFF;
                $carry >>= 8;
            }
            while ($carry > 0) {
                $bytes[] = $carry & 0xFF;
                $carry >>= 8;
            }
        }

        return count($bytes) + (strlen($s) - strlen(ltrim($s, '1')));
    }

    /** The texts of a block that a content check should read: the payee name and the note. */
    public static function text(mixed $pay): string
    {
        $def = is_array($pay) && is_string($pay['format'] ?? null) ? (self::formats()[$pay['format']] ?? null) : null;
        if (! $def) {
            return '';
        }
        $name = $pay['fields'][$def['payee']] ?? '';

        return trim((is_scalar($name) ? (string) $name : '').' '.(is_scalar($pay['note'] ?? null) ? (string) $pay['note'] : ''));
    }

    /** Control, format (zero-width, bidi override) and line-break characters never belong in a payee name or note. */
    private static function hasControl(string $v): bool
    {
        return (bool) preg_match('/[\p{Cc}\p{Cf}]/u', $v);
    }

    /**
     * What the public page prints. Null when the block holds nothing usable (unknown format, a missing required field),
     * so it is simply not shown.
     *
     * @return array{format:string, scheme:string, payee:string, rows:array, amount:string, currency:string, note:string, open:bool, pay:array}|null
     */
    public static function view(?array $pay): ?array
    {
        $def = self::formats()[$pay['format'] ?? ''] ?? null;
        if (! $def) {
            return null;
        }
        [$clean, $errors] = self::clean($pay);
        // An amount stored before the rules were this exact does not take the block off the page: the browser checks it too.
        if (preg_match('/^[0-9]{1,13}([.,][0-9]{1,9})?$/D', $clean['amount'] ?? '')) {
            unset($errors['settings.pay.amount']);
        }
        if (! $clean || $errors !== []) {
            return null;
        }
        $rows = [];
        foreach ($def['fields'] as $f) {
            if (($clean['fields'][$f['key']] ?? '') !== '' && $f['key'] !== $def['payee']) {
                $rows[] = ['label' => __($f['label']), 'value' => $clean['fields'][$f['key']], 'mono' => ! empty($f['mono'])];
            }
        }
        $currency = $clean['fields']['currency'] ?? $def['currencies'][0];
        if ($clean['format'] === 'solana' && ($clean['fields']['splToken'] ?? '') !== '') {
            $currency = 'SPL';
        }

        return [
            'format' => $clean['format'],
            'scheme' => $def['name'],
            'payee' => $clean['fields'][$def['payee']] ?? '',
            'rows' => $rows,
            'amount' => $clean['amount'],
            'currency' => $currency,
            'note' => $clean['note'],
            'open' => $clean['open_amount'],
            'pay' => $clean,
        ];
    }
}
