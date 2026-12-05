<?php

namespace App\Swagger\V1;

use OpenApi\Attributes as OA;

/** Docs only: routes/api.php v1/topic/*. No runtime use. */
class TopicDocs
{
    #[OA\Post(
        path: '/v1/topic/getAll',
        operationId: 'v1TopicGetAll',
        summary: 'Paginated topic list with scores (TopicController::getAll)',
        security: [],
        tags: ['Topic'],
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(
            required: ['page_number', 'page_size', 'asofdate', 'algorithm', 'asof'],
            properties: [
                new OA\Property(property: 'page_number', type: 'integer', example: 1),
                new OA\Property(property: 'page_size', type: 'integer', example: 20),
                new OA\Property(property: 'namespace_id', type: 'integer', nullable: true, example: 1),
                new OA\Property(property: 'asofdate', type: 'number', description: 'Unix timestamp', example: 1700000000),
                new OA\Property(property: 'algorithm', type: 'string', example: 'blind_popularity'),
                new OA\Property(property: 'asof', type: 'string', example: 'default'),
                new OA\Property(property: 'search', type: 'string', nullable: true),
                new OA\Property(property: 'page', type: 'string', nullable: true),
                new OA\Property(property: 'topic_tags', type: 'array', items: new OA\Items(type: 'integer')),
                new OA\Property(property: 'exclude_bots', type: 'boolean', description: 'Scores without bot support'),
            ]
        )),
        responses: [
            new OA\Response(response: 200, description: 'TopicResource; status_code 404 "No data found" when empty', content: new OA\JsonContent(properties: [
                new OA\Property(property: 'status_code', type: 'integer', example: 200),
                new OA\Property(property: 'message', type: 'string', example: 'Success'),
                new OA\Property(property: 'error', nullable: true, example: null),
                new OA\Property(property: 'data', type: 'object', nullable: true, properties: [
                    new OA\Property(property: 'topic', type: 'array', items: new OA\Items(type: 'object')),
                    new OA\Property(property: 'total_count', type: 'integer'),
                ]),
            ])),
            new OA\Response(response: 422, ref: '#/components/responses/V1LaravelValidationError'),
            new OA\Response(response: 500, ref: '#/components/responses/V1ServerError'),
        ]
    )]
    public function getAll(): void
    {
    }
}
