<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Lets a request through with a valid Passport token (api guard) or an X-Api-Token header
 * equal to services.canonizer.api_token (constant-time). An empty configured token turns
 * the header option off. Anything else gets the same 401 as auth:api.
 */
class AuthenticateApiOrServiceToken
{
    public function handle(Request $request, Closure $next): Response
    {
        $token = (string) config('services.canonizer.api_token');
        $given = (string) $request->header('X-Api-Token', '');

        if ($token !== '' && hash_equals($token, $given)) {
            return $next($request);
        }

        if (Auth::guard('api')->check()) {
            Auth::shouldUse('api');
            return $next($request);
        }

        throw new AuthenticationException('Unauthenticated.', ['api']);
    }
}
