<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/** Applies the signed-in user's locale (en|ar) to the request. Arabic switches the document to RTL in the layout. */
class SetUserLocale
{
    public const LOCALES = ['en', 'ar'];

    public function handle(Request $request, Closure $next)
    {
        $locale = $request->user()?->locale ?? 'en';
        if (! in_array($locale, self::LOCALES, true)) { $locale = 'en'; }
        app()->setLocale($locale);
        Carbon::setLocale($locale);

        return $next($request);
    }
}
