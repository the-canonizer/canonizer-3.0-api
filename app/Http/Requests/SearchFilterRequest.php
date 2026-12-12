<?php

namespace App\Http\Requests;

class SearchFilterRequest extends ApiFormRequest
{
    public function rules(): array
    {
        return [
            'type' => 'required|string',
            'nick_ids' => 'nullable|array',
            'nick_ids.*' => 'integer',
            'page_number' => 'nullable|integer|min:1',
            'page_size' => 'nullable|integer|min:1',
            'score' => 'nullable|numeric',
            'asofdate' => 'nullable|numeric',
        ];
    }
}
