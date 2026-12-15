<?php

namespace App\Http\Requests;

use App\Services\Api\v1\AlgorithmService;
use Illuminate\Validation\Rule;

/**
 * Allowlists `algorithm` before SupportAndScoreCount dispatches Algorithm::{$algorithm}().
 * Used by POST v3/support-and-score-count and POST v3/camp-total-support-score.
 */
class SupportScoreAlgorithmRequest extends ApiFormRequest
{
    public function rules(): array
    {
        return [
            'algorithm' => ['required', 'string', Rule::in(AlgorithmService::getAlgorithmKeyList('timeline'))],
        ];
    }
}
