<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use App\Helpers\ResponseInterface;

class UpdateAiAgentRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Ownership is enforced by AiAgentController's scoped query (404 for anything not the caller's bot).
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            'first_name' => 'sometimes|required|string|max:100',
            'last_name' => 'sometimes|required|string|max:100',
            // Same password policy as registration (ValidationRules::getRegistrationValidationRules).
            'password' => ['sometimes', 'required', 'string', 'regex:/^(?=.*?[a-z])(?=.*?[0-9])(?=.*?[^\w\s]).{8,}$/', 'confirmed'],
        ];
    }

    protected function failedValidation(Validator $validator)
    {
        throw new HttpResponseException(
            app(ResponseInterface::class)->apiJsonResponse(422, 'The given data was invalid.', null, $validator->errors()->messages())
        );
    }
}
