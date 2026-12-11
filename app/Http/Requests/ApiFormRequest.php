<?php

namespace App\Http\Requests;

use App\Http\Resources\ErrorResource;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

/**
 * Base for new FormRequests (Build 2 M3): a failed validation returns 400 with the
 * ErrorResource envelope {status_code, message, error, data}, like App\Http\Request\Validate.
 */
abstract class ApiFormRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function failedValidation(Validator $validator)
    {
        throw new HttpResponseException((new ErrorResource((object) [
            "status_code" => 400,
            "message" => "The given data was invalid.",
            "error" => $validator->errors(),
        ]))->response()->setStatusCode(400));
    }
}
