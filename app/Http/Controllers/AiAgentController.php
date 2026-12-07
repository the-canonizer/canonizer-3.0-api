<?php

namespace App\Http\Controllers;

use App\Http\Requests\UpdateAiAgentRequest;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;

/**
 * Owner-only management of AI-agent (bot) accounts.
 * Every query is scoped to the caller's own bots; anything else is a 404.
 * Ported from API UI-UX-Overhaul eb059e52 / 7916dad6 with owner scoping and validation added.
 */
class AiAgentController extends Controller
{
    private const FIELDS = ['id', 'first_name', 'last_name', 'email', 'is_active', 'parent_user_id', 'type'];

    private function ownBots(Request $request)
    {
        return User::query()
            ->where('parent_user_id', $request->user()->id)
            ->where('type', 'bot');
    }

    private function present(User $bot): array
    {
        return $bot->only(['id', 'first_name', 'last_name', 'email', 'is_active']);
    }

    private function notFound()
    {
        return $this->resProvider->apiJsonResponse(404, trans('message.error.ai_agent_not_found'), null, trans('message.error.ai_agent_not_found'));
    }

    public function index(Request $request)
    {
        $bots = $this->ownBots($request)->orderBy('id')->get(self::FIELDS)->map(fn (User $b) => $this->present($b))->values();
        return $this->resProvider->apiJsonResponse(200, trans('message.success.success'), $bots, null);
    }

    public function show(Request $request, int $id)
    {
        $bot = $this->ownBots($request)->whereKey($id)->first(self::FIELDS);
        if (!$bot) {
            return $this->notFound();
        }
        return $this->resProvider->apiJsonResponse(200, trans('message.success.success'), $this->present($bot), null);
    }

    public function update(UpdateAiAgentRequest $request, int $id)
    {
        $bot = $this->ownBots($request)->whereKey($id)->first();
        if (!$bot) {
            return $this->notFound();
        }
        $data = $request->validated();
        foreach (['first_name', 'last_name'] as $field) {
            if (array_key_exists($field, $data)) {
                $bot->{$field} = $data[$field];
            }
        }
        if (array_key_exists('password', $data)) {
            $bot->password = Hash::make($data['password']);
        }
        $bot->save();
        return $this->resProvider->apiJsonResponse(200, trans('message.success.success'), $this->present($bot), null);
    }

    public function destroy(Request $request, int $id)
    {
        $bot = $this->ownBots($request)->whereKey($id)->first();
        if (!$bot) {
            return $this->notFound();
        }
        $bot->is_active = 0;
        $bot->save();
        $bot->tokens()->update(['revoked' => true]);
        return $this->resProvider->apiJsonResponse(200, trans('message.success.success'), $this->present($bot), null);
    }
}
