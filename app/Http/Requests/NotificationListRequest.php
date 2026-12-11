<?php

namespace App\Http\Requests;

class NotificationListRequest extends ApiFormRequest
{
    public function rules(): array
    {
        return [
            'per_page' => 'nullable|integer|min:0',
            'is_seen' => 'nullable|in:0,1',
            'type' => 'nullable|string',
        ];
    }
}
