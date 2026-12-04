<?php

namespace App\Services;

use App\Http\Controllers\TopicController;
use App\Http\Request\Validate;
use Illuminate\Http\Request;

/**
 * Runs the logic behind canonizer/api/commit/change and canonizer/api/agree-to-change
 * in-process, for the tree job (replaces the old HTTP loopback into this API).
 */
class ChangeLiveService
{
    public function commit(array $data): array
    {
        return $this->dispatch('commitAndNotifyChange', $data);
    }

    public function agreeForLive(array $data): array
    {
        return $this->dispatch('agreeToChangeForLiveJob', $data);
    }

    private function dispatch(string $method, array $data): array
    {
        $request = Request::create('', 'POST', $data + ['called_from_service' => true]);
        $request->attributes->set('internal_service_call', true);

        $response = app(TopicController::class)->{$method}($request, app(Validate::class));

        return (array) $response->getData(true);
    }
}
