<?php

namespace App\Http\Requests;

use App\Http\Resources\ErrorResource;
use App\Services\Api\v1\AlgorithmService;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Validation\Rule;

/**
 * POST v1/tree/get (Build 6 M2). Same rules as TreeStoreRequest, but `algorithm` must be on the
 * timeline algorithm list because CampService dispatches it as $algorithmService->{$algorithm}.
 * An unlisted algorithm gets the 400 ErrorResource envelope (D-049); every other failure keeps
 * TreeStoreRequest's existing 422 / 404 envelope.
 */
class TreeFindRequest extends TreeStoreRequest
{
    public function rules(): array
    {
        $rules = parent::rules();
        if ($this->method() === 'POST') {
            // One argument only: a second argument makes getAlgorithmKeyList return [$algo].
            $rules['algorithm'] = ['required', 'string', Rule::in(AlgorithmService::getAlgorithmKeyList('timeline'))];
        }
        return $rules;
    }

    public static function invalidAlgorithmResponse($errors)
    {
        return (new ErrorResource((object) [
            'status_code' => 400,
            'message' => 'The given data was invalid.',
            'error' => $errors,
        ]))->response()->setStatusCode(400);
    }

    protected function failedValidation(Validator $validator)
    {
        $failed = $validator->failed();
        $onlyAlgorithmNotListed = array_keys($failed) === ['algorithm'] && isset($failed['algorithm']['In']);

        if ($onlyAlgorithmNotListed) {
            throw new HttpResponseException(self::invalidAlgorithmResponse($validator->errors()));
        }

        parent::failedValidation($validator);
    }
}
