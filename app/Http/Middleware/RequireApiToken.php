<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RequireApiToken
{
    public function handle(Request $request, Closure $next): Response
    {
        $token = config('testigo.api_token');

        abort_if(blank($token), 503, 'The API is off. Set TESTIGO_API_TOKEN to use it.');
        abort_unless(hash_equals($token, (string) $request->bearerToken()), 401, 'Invalid token.');

        return $next($request);
    }
}
