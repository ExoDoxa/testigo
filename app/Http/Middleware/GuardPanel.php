<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** The panel shows customer data, so away from a local machine it needs a password. */
class GuardPanel
{
    public function handle(Request $request, Closure $next): Response
    {
        $password = config('testigo.panel_password');

        if (blank($password)) {
            abort_unless(app()->environment('local', 'testing'), 403, 'Set TESTIGO_PANEL_PASSWORD to open the panel.');

            return $next($request);
        }

        if (! hash_equals($password, (string) $request->getPassword())) {
            return response('Password required.', 401, ['WWW-Authenticate' => 'Basic realm="Testigo"']);
        }

        return $next($request);
    }
}
