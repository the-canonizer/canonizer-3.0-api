<?php

namespace App\Http\Controllers;

use App\Http\Resources\Authentication\UserResource;
use App\Http\Resources\ErrorResource;

use App\Helpers\ResponseInterface;
use AllowDynamicProperties;
use Illuminate\Routing\Controller as BaseController;

#[AllowDynamicProperties]
abstract class Controller extends BaseController
{
    /**
     * Common response among all the classes.
     *
     * @var ResponseInterface
     */
    protected $resProvider;

    public function __construct(ResponseInterface $resProvider)
    {
        $this->resProvider = $resProvider;
    }

    /**
     * Password-grant client credentials from config only (no hard-coded fallback).
     * Returns null when either value is not configured.
     */
    protected function passwordGrantClient(): ?array
    {
        $id = config('services.passport.password_client_id');
        $secret = config('services.passport.password_client_secret');
        if (empty($id) || empty($secret)) {
            return null;
        }
        return ['client_id' => (string) $id, 'client_secret' => (string) $secret];
    }

    /** Shared {auth, user} token payload for password, OTP and passkey login. */
    protected function getTokenResponse($generateToken, $user)
    {
        if ($generateToken->status_code == 200) {
            $data = [
                "auth" => $generateToken->data,
                "user" => new UserResource($user),
            ];
            $status = 200;
            $message = trans('message.success.success');
            return $this->resProvider->apiJsonResponse($status, $message, $data, null);
        }
        return (new ErrorResource($generateToken))->response()->setStatusCode($generateToken->status_code);
    }
}
