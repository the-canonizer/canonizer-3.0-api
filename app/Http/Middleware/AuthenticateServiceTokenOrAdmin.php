<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Rebuild routes (tree/all, timeline/all, adding-specific-topic): a constant-time X-Api-Token
 * match (empty configured token turns the header option off), or a Passport user on the api
 * guard whose type is admin. No credentials: 401. Signed-in non-admin: 403.
 */
class AuthenticateServiceTokenOrAdmin
{
    public function handle(Request $request, Closure $next): Response
    {
        $token = (string) config('services.canonizer.api_token');
        $given = (string) $request->header('X-Api-Token', '');

        if ($token !== '' && hash_equals($token, $given)) {
            return $next($request);
        }

        $guard = Auth::guard('api');
        if (!$guard->check()) {
            throw new AuthenticationException('Unauthenticated.', ['api']);
        }

        if ($guard->user()->type !== 'admin') {
            abort(403, 'Forbidden.');
        }

        Auth::shouldUse('api');
        return $next($request);
    }
}
