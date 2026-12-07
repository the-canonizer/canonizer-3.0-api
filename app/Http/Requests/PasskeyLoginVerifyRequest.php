<?php

namespace App\Http\Requests;

use App\Http\Request\ValidationMessages;
use App\Http\Request\ValidationRules;
use App\Http\Resources\ErrorResource;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

class PasskeyLoginVerifyRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return (new ValidationRules)->getPasskeyLoginVerifyRules();
    }

    public function messages(): array
    {
        return (new ValidationMessages)->getPasskeyMessages();
    }

    /** 400 with the ErrorResource shape, as the UI-UX passkey endpoints return. */
    protected function failedValidation(Validator $validator)
    {
        throw new HttpResponseException((new ErrorResource((object) ["status_code" => 400, "message" => "The given data was invalid.", "error" => $validator->errors()]))->response()->setStatusCode(400));
    }
}
