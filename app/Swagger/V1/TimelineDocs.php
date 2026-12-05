<?php

namespace App\Swagger\V1;

use OpenApi\Attributes as OA;

/** Docs only: routes/api.php v1/timeline/*. No runtime use. */
class TimelineDocs
{
    #[OA\Post(
        path: '/v1/timeline/store',
        operationId: 'v1TimelineStore',
        summary: 'Recompute and store a topic timeline (TimelineController::store)',
        security: [['serviceApiToken' => []], ['passportBearer' => []]],
        tags: ['Timeline'],
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(
            required: ['topic_num', 'algorithm'],
            properties: [
                new OA\Property(property: 'topic_num', type: 'integer', example: 88),
                new OA\Property(property: 'algorithm', type: 'string', example: 'blind_popularity'),
                new OA\Property(property: 'asofdate', type: 'integer', description: 'Unix timestamp of the event'),
                new OA\Property(property: 'update_all', type: 'integer', enum: [0, 1]),
                new OA\Property(property: 'message', type: 'string'),
                new OA\Property(property: 'type', type: 'string'),
                new OA\Property(property: 'id', type: 'integer'),
                new OA\Property(property: 'old_parent_id', type: 'integer'),
                new OA\Property(property: 'new_parent_id', type: 'integer'),
                new OA\Property(property: 'url', type: 'string'),
            ]
        )),
        responses: [
            new OA\Response(response: 200, ref: '#/components/responses/V1Timeline'),
            new OA\Response(response: 401, ref: '#/components/responses/V1Unauthorized'),
            new OA\Response(response: 422, ref: '#/components/responses/V1LaravelValidationError'),
            new OA\Response(response: 500, ref: '#/components/responses/V1ServerError'),
        ]
    )]
    public function store(): void
    {
    }

    #[OA\Post(
        path: '/v1/timeline/get',
        operationId: 'v1TimelineGet',
        summary: 'Get a topic timeline, computing it when missing (TimelineController::find)',
        security: [],
        tags: ['Timeline'],
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(
            required: ['topic_num', 'algorithm'],
            properties: [
                new OA\Property(property: 'topic_num', type: 'integer', example: 88),
                new OA\Property(property: 'algorithm', type: 'string', example: 'blind_popularity'),
                new OA\Property(property: 'update_all', type: 'integer', enum: [0, 1]),
            ]
        )),
        responses: [
            new OA\Response(response: 200, ref: '#/components/responses/V1Timeline'),
            new OA\Response(response: 422, ref: '#/components/responses/V1LaravelValidationError'),
            new OA\Response(response: 500, ref: '#/components/responses/V1ServerError'),
        ]
    )]
    public function get(): void
    {
    }

    #[OA\Get(
        path: '/v1/timeline/all',
        operationId: 'v1TimelineAll',
        summary: 'Recompute every topic timeline (runs timeline:all synchronously). Public and expensive.',
        security: [],
        tags: ['Timeline'],
        responses: [
            new OA\Response(response: 200, description: 'Done', content: new OA\JsonContent(ref: '#/components/schemas/V1Message', example: ['message' => 'All topic timelines generated successfully.'])),
        ]
    )]
    public function all(): void
    {
    }
}
