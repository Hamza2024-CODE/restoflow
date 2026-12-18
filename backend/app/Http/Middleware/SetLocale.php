<?php

namespace App\Http\Middleware;

use App\Enums\SupportedLocale;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;
use Symfony\Component\HttpFoundation\Response;

class SetLocale
{
    public function handle(Request $request, Closure $next): Response
    {
        $supported = SupportedLocale::values();

        $candidate = $request->query('lang')
            ?? $request->header('X-Locale')
            ?? $request->user()?->locale
            ?? config('restaurant_os.locales.default', 'en');

        $locale = in_array($candidate, $supported, true) ? (string) $candidate : 'en';
        App::setLocale($locale);

        $response = $next($request);
        $response->headers->set('Content-Language', $locale);

        return $response;
    }
}
