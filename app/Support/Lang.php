<?php

namespace App\Support;

/**
 * Small helpers around the site language (config/languages.php).
 * A class instead of global functions so no composer autoload change is needed.
 */
class Lang
{
    /** All configured languages, keyed by code. */
    public static function supported(): array
    {
        return config('languages.supported', []);
    }

    /** Active language code. */
    public static function current(): string
    {
        return app()->getLocale();
    }

    /** "ltr" or "rtl" for the active language. */
    public static function dir(): string
    {
        return config('languages.supported.' . app()->getLocale() . '.dir', 'ltr');
    }

    public static function isRtl(): bool
    {
        return self::dir() === 'rtl';
    }

    public static function isValid(?string $code): bool
    {
        return is_string($code) && $code !== '' && array_key_exists($code, self::supported());
    }
}
