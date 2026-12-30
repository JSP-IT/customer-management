<?php

namespace App\Support;

/** Texts from outside (files, other applications) as plain text of a known length. */
final class Text
{
    /** Plain text on one line, without control characters. Empty for anything that is not a text of at most $max characters. */
    public static function line(mixed $value, int $max): string
    {
        if (! is_string($value) || ! mb_check_encoding($value, 'UTF-8')) {
            return '';
        }
        $text = trim((string) preg_replace('/[\p{C}\s]+/u', ' ', $value));

        return mb_strlen($text) > $max ? '' : $text;
    }

    /** Plain text that keeps its lines, without empty lines. Empty for anything that is not a text of at most $max characters. */
    public static function lines(mixed $value, int $max): string
    {
        if (! is_string($value) || ! mb_check_encoding($value, 'UTF-8')) {
            return '';
        }
        $lines = array_map(fn (string $line) => self::line($line, PHP_INT_MAX), preg_split('/\R/u', $value) ?: []);
        $text = implode("\n", array_values(array_filter($lines, fn (string $line) => $line !== '')));

        return mb_strlen($text) > $max ? '' : $text;
    }

    /** An absolute http or https address of at most 500 characters, or null. */
    public static function webAddress(mixed $url): ?string
    {
        if (! is_string($url) || mb_strlen($url) > 500 || preg_match('/[\s<>"\\\\]/', $url) === 1 || filter_var($url, FILTER_VALIDATE_URL) === false) {
            return null;
        }

        return in_array(strtolower((string) parse_url($url, PHP_URL_SCHEME)), ['http', 'https'], true) ? $url : null;
    }
}
