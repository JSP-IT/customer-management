<?php

namespace App\Support;

use Carbon\CarbonInterface;

/** Locale-aware formatting of dates for the user interface. */
final class Format
{
    public static function date(?CarbonInterface $date): string
    {
        if ($date === null) {
            return '–';
        }

        return app()->getLocale() === 'fi' ? $date->format('j.n.Y') : $date->format('j M Y');
    }

    /** Date and time (24-hour clock) in the application's time zone. */
    public static function dateTime(?CarbonInterface $time): string
    {
        if ($time === null) {
            return '–';
        }
        $local = $time->copy()->setTimezone(config('app.timezone'));

        return self::date($local).' '.$local->format('H:i');
    }

    /** Machine-readable date for <time datetime> and CSV files. */
    public static function iso(?CarbonInterface $date): string
    {
        return $date?->toDateString() ?? '';
    }
}
