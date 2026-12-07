<?php

namespace App\Http\Controllers;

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
}
