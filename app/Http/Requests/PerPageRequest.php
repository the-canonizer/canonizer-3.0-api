<?php

namespace App\Http\Requests;

class PerPageRequest extends ApiFormRequest
{
    public function rules(): array
    {
        return [
            'per_page' => 'nullable|integer|min:1',
        ];
    }
}
