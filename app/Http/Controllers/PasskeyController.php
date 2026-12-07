<?php

namespace App\Http\Controllers;

use App\Helpers\ResponseInterface;
use App\Http\Requests\PasskeyLoginVerifyRequest;
use App\Http\Requests\PasskeyRegisterRequest;
use App\Models\UserPasskey;
use App\Services\PasskeyService;
use Exception;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class PasskeyController extends Controller
{
    private PasskeyService $passkeys;

    public function __construct(ResponseInterface $resProvider, PasskeyService $passkeys)
    {
        $this->resProvider = $resProvider;
        $this->passkeys = $passkeys;
    }

    public function registerOptions(Request $request)
    {
        try {
            $options = $this->passkeys->registrationOptions($request->user());
            return $this->resProvider->apiJsonResponse(200, trans('message.success.success'), $options, null);
        } catch (Exception $e) {
            return $this->failure($e);
        }
    }

    public function registerVerify(PasskeyRegisterRequest $request)
    {
        try {
            $passkey = $this->passkeys->register($request->user(), $request->input('credential'), $request->input('label'));
            return $this->resProvider->apiJsonResponse(200, trans('message.success.success'), $passkey->toPublicArray(), null);
        } catch (Exception $e) {
            return $this->failure($e);
        }
    }

    /**
     * Any `email` in the body is accepted for backwards compatibility but ignored:
     * login is discoverable-credential only, so the response never depends on it.
     */
    public function loginOptions()
    {
        try {
            return $this->resProvider->apiJsonResponse(200, trans('message.success.success'), $this->passkeys->loginOptions(), null);
        } catch (Exception $e) {
            return $this->failure($e);
        }
    }

    /**
     * Verifies the assertion, then issues a token exactly like the email/password
     * login (same Passport password grant, same {auth, user} payload).
     */
    public function loginVerify(PasskeyLoginVerifyRequest $request)
    {
        try {
            // Unverified accounts are rejected (402) inside login(), before any usage is recorded.
            $user = $this->passkeys->login($request->input('challenge_id'), $request->input('credential'));
            $user->is_admin = ($user->type == 'admin') ? true : false;

            // Same token issuance as UserController::loginUser: internal /oauth/token dispatch
            // (no HTTP self-call), using the configured password-grant client and master password.
            $client = $this->passwordGrantClient();
            $master = env('PASSPORT_MASTER_PASSWORD');
            if ($client === null || !is_string($master) || $master === '') {
                Log::error('Passkey login: password-grant client or PASSPORT_MASTER_PASSWORD is not configured.');
                return $this->resProvider->apiJsonResponse(500, trans('message.error.exception'), null, null);
            }
            $dispatchRequest = Request::create('/oauth/token', 'POST', ['grant_type' => 'password'] + $client + [
                'username' => $user->email,
                'password' => $master,
                'scope' => '*',
            ]);
            $response = app()->handle($dispatchRequest);
            $generateToken = (object) [
                'status_code' => $response->getStatusCode(),
                'data' => json_decode($response->getContent()),
            ];
            return $this->getTokenResponse($generateToken, $user);
        } catch (Exception $e) {
            return $this->failure($e);
        }
    }

    public function index(Request $request)
    {
        $list = UserPasskey::where('user_id', $request->user()->id)->orderBy('id')->get()
            ->map(function ($p) {
                return $p->toPublicArray();
            })->values();
        return $this->resProvider->apiJsonResponse(200, trans('message.success.success'), $list, null);
    }

    public function destroy(Request $request, $id)
    {
        $passkey = UserPasskey::where('id', $id)->where('user_id', $request->user()->id)->first();
        if (!$passkey) {
            return $this->resProvider->apiJsonResponse(404, trans('message.passkey.not_found'), null, null);
        }
        $passkey->delete();
        return $this->resProvider->apiJsonResponse(200, trans('message.passkey.deleted'), null, null);
    }

    /**
     * Service exceptions carry an HTTP status as their code and a client-safe message.
     * Anything else (DB errors, HTTP failures, misconfiguration) is logged and returned
     * as a generic 500 so internals never reach the client.
     */
    private function failure(Exception $e)
    {
        if (in_array($e->getCode(), [400, 402, 403, 404, 409], true)) {
            return $this->resProvider->apiJsonResponse($e->getCode(), $e->getMessage(), null, null);
        }
        Log::error($e);
        return $this->resProvider->apiJsonResponse(500, trans('message.error.exception'), null, null);
    }
}
