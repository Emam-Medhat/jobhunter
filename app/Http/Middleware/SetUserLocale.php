<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/**
 * Applies the request locale (en|ar). A signed-in user's stored preference wins;
 * guests get the locale they picked, kept in the session. Arabic switches the
 * document to RTL in the layout.
 */
class SetUserLocale
{
    public const LOCALES = ['en', 'ar'];

    public function handle(Request $request, Closure $next)
    {
        $locale = $request->user()?->locale ?? $request->session()->get('locale') ?? 'en';
        if (! in_array($locale, self::LOCALES, true)) { $locale = 'en'; }
        app()->setLocale($locale);
        Carbon::setLocale($locale);

        return $next($request);
    }
}
