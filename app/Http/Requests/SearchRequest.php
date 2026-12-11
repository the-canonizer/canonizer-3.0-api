<?php

namespace App\Http\Requests;

class SearchRequest extends ApiFormRequest
{
    public function rules(): array
    {
        return [
            'term' => 'nullable|string',
            'type' => 'nullable|string',
            'size' => 'nullable|integer|min:0',
            'page' => 'nullable|integer|min:1',
        ];
    }
}
