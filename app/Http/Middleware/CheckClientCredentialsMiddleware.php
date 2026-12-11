<?php
namespace App\Http\Middleware;

use App\Http\Resources\ErrorResource;
use Closure;
use Illuminate\Http\Request;
use Laravel\Passport\AccessToken;
use Laravel\Passport\Contracts\ScopeAuthorizable;
use Laravel\Passport\Exceptions\MissingScopeException;
use Laravel\Passport\Http\Middleware\ValidateToken;
use Symfony\Bridge\PsrHttpMessage\Factory\PsrHttpFactory;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Client-credentials guard (Passport 13 port of the old CheckCredentials subclass).
 * Keeps the old responses: 403 JSON for a non-Bearer header, 403 ErrorResource for a bad token.
 */
class CheckClientCredentialsMiddleware extends ValidateToken
{
    public function handle(Request $request, Closure $next, string ...$scopes): Response
    {
        if (config('services.passport.bypass_client_credentials') && app()->environment('testing')) {
            return $next($request);
        }

        if (strpos((string) $request->header('Authorization'), 'Bearer ') !== 0) {
            return response()->json(['message' => 'Invalid authorization header'], 403);
        }

        try {
            $psr = $this->server->validateAuthenticatedRequest((new PsrHttpFactory)->createRequest($request));
            $token = AccessToken::fromPsrRequest($psr);
        } catch (Throwable $e) {
            $res = (object) [
                "status_code" => 403,
                "message"     => "",
                "error"       => "Invalid token or expired token",
                "data"        => null,
            ];
            return (new ErrorResource($res))->response()->setStatusCode(403);
        }

        $this->validate($token, ...$scopes);

        return $next($request);
    }

    protected function validate(ScopeAuthorizable $token, string ...$scopes): void
    {
        foreach ($scopes as $scope) {
            if ($token->cant($scope)) {
                throw new MissingScopeException($scope);
            }
        }
    }
}
