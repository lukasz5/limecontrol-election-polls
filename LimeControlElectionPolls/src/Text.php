<?php
// SPDX-License-Identifier: GPL-2.0-or-later

/**
 * Interface language. Polish source strings are the message keys and lang/en.php holds the English texts.
 * Administrators who use LimeSurvey in Polish see Polish. Every other administration language gets English.
 */
final class LcepText
{
    private static $forced;
    private static $catalog;

    public static function language(): string
    {
        if (self::$forced !== null) {
            return self::$forced;
        }
        if (!function_exists('App') || !class_exists('CWebApplication', false) || !App() instanceof CWebApplication) {
            return 'pl';
        }
        // plugins/direct does not apply the administrator's language, so the session value comes first.
        $language = App()->session['adminlang'] ?? '';
        if (!is_string($language) || $language === '' || $language === 'auto') {
            $language = (string) App()->getLanguage();
        }
        return preg_match('/^pl(?:[-_]|$)/i', $language) ? 'pl' : 'en';
    }

    /** Run a callback in a fixed language, for example to build a Polish ballot for Polish voters. */
    public static function using(string $language, callable $callback)
    {
        $previous = self::$forced;
        self::$forced = $language;
        try {
            return $callback();
        } finally {
            self::$forced = $previous;
        }
    }

    /** Arguments replace {0}, {1}… in one pass. Callers escape them for the context they print to. */
    public static function t(string $message, array $arguments = []): string
    {
        if (self::language() === 'en') {
            self::$catalog = self::$catalog ?? require dirname(__DIR__) . '/lang/en.php';
            $message = self::$catalog[$message] ?? $message;
        }
        if (!$arguments) {
            return $message;
        }
        $replace = [];
        foreach (array_values($arguments) as $index => $value) {
            $replace['{' . $index . '}'] = (string) $value;
        }
        return strtr($message, $replace);
    }

    public static function map(array $labels): array
    {
        return array_map([self::class, 't'], $labels);
    }

    public static function number($value, int $precision = 0, string $thousands = "\u{00a0}"): string
    {
        return self::language() === 'pl'
            ? number_format((float) $value, $precision, ',', $thousands)
            : number_format((float) $value, $precision, '.', ',');
    }

    /** An ISO calendar date in the reader's convention. */
    public static function date(string $iso): string
    {
        if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $iso, $m)) {
            return $iso;
        }
        if (self::language() === 'pl') {
            return $m[3] . '.' . $m[2] . '.' . $m[1];
        }
        $months = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
        return (int) $m[3] . ' ' . ($months[(int) $m[2] - 1] ?? $m[2]) . ' ' . $m[1];
    }

    /** Integer cents, grouped for display or plain for an input field. */
    public static function money(int $cents, bool $grouped = true, string $thousands = "\u{00a0}"): string
    {
        $polish = self::language() === 'pl';
        $whole = (string) intdiv(abs($cents), 100);
        if ($grouped) {
            $whole = preg_replace('/\B(?=(\d{3})+(?!\d))/', $polish ? $thousands : ',', $whole);
        }
        return ($cents < 0 ? '−' : '') . $whole . ($polish ? ',' : '.')
            . str_pad((string) (abs($cents) % 100), 2, '0', STR_PAD_LEFT);
    }
}
