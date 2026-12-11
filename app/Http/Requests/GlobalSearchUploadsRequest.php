<?php

namespace App\Http\Requests;

class GlobalSearchUploadsRequest extends ApiFormRequest
{
    public function rules(): array
    {
        return [
            'query' => 'nullable|string|max:255',
            'date' => 'nullable|integer',
        ];
    }
}
