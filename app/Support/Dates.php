<?php

namespace App\Support;

use Carbon\CarbonInterface;

/** Formats a timestamp for the current locale. Arabic month names without needing the intl extension; digits stay Western, as used in Egypt. */
class Dates
{
    private const AR_MONTHS = [1 => 'يناير', 'فبراير', 'مارس', 'أبريل', 'مايو', 'يونيو', 'يوليو', 'أغسطس', 'سبتمبر', 'أكتوبر', 'نوفمبر', 'ديسمبر'];

    /** A valid IANA zone name, or null. Anything not in PHP's own list is dropped. */
    public static function validZone(?string $zone): ?string
    {
        return $zone !== null && $zone !== '' && in_array($zone, \DateTimeZone::listIdentifiers(), true) ? $zone : null;
    }

    /** The signed-in person's chosen zone, else the app zone. The fallback is visible on the Appearance page. */
    public static function zone(): string
    {
        return self::validZone(auth()->user()?->timezone) ?? config('app.timezone');
    }

    public static function format(?CarbonInterface $at, bool $withTime = true): string
    {
        if (! $at) {
            return '';
        }
        $at = $at->copy()->timezone(self::zone());
        $month = (int) $at->format('n');

        if (app()->getLocale() === 'ar') {
            $out = $at->format('j').' '.self::AR_MONTHS[$month].' '.$at->format('Y');
            if ($withTime) {
                $out .= '، '.$at->format('g:i').' '.($at->format('A') === 'AM' ? 'ص' : 'م');
            }

            return $out;
        }

        $out = $at->format('j').' '.$at->format('M').' '.$at->format('Y');
        if ($withTime) {
            $out .= ', '.$at->format('g:i A');
        }

        return $out;
    }
}
