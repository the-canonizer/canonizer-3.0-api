<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Service-only routes: lets a request through only with an X-Api-Token header equal to
 * services.canonizer.api_token (constant-time). An empty configured token rejects everything.
 * A user's Passport token does not pass (build 2 milestone 2). Anything else gets a 401.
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

        throw new AuthenticationException('Unauthenticated.', ['api']);
    }
}
