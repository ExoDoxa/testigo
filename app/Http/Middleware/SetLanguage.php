<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class SetLanguage
{
    public const LOCALES = ['es', 'en'];

    public function handle(Request $request, Closure $next): Response
    {
        app()->setLocale(session('locale') ?? $request->getPreferredLanguage(self::LOCALES));

        return $next($request);
    }
}
