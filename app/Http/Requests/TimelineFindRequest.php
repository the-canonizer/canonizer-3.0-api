<?php

namespace App\Http\Requests;

use App\Services\Api\v1\AlgorithmService;
use Illuminate\Validation\Rule;

/**
 * Build 6 M1: POST v1/timeline/get. `algorithm` is allowlisted against the timeline list before
 * it reaches the `timeline:all` command or $algorithmService->{$algorithm}; failures return the
 * 400 ErrorResource envelope. getAlgorithmKeyList() is called with no second argument on purpose:
 * a non-empty one makes it return [$algo], which would allow anything.
 */
class TimelineFindRequest extends ApiFormRequest
{
    public function rules(): array
    {
        return [
            'topic_num' => 'required|integer',
            'algorithm' => ['required', 'string', Rule::in(AlgorithmService::getAlgorithmKeyList('timeline'))],
        ];
    }
}
