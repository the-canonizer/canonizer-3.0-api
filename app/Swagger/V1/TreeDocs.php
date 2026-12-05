<?php

namespace App\Swagger\V1;

use OpenApi\Attributes as OA;

/** Docs only: routes/api.php v1/tree/*. No runtime use. */
class TreeDocs
{
    #[OA\Post(
        path: '/v1/tree/store',
        operationId: 'v1TreeStore',
        summary: 'Recompute and store a topic tree (TreeController::store)',
        security: [['serviceApiToken' => []], ['passportBearer' => []]],
        tags: ['Tree'],
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(
            required: ['topic_num', 'asofdate', 'algorithm'],
            properties: [
                new OA\Property(property: 'topic_num', type: 'integer', minimum: 1, description: 'Must exist in topic.topic_num', example: 88),
                new OA\Property(property: 'asofdate', type: 'number', description: 'Unix timestamp', example: 1700000000),
                new OA\Property(property: 'algorithm', type: 'string', example: 'blind_popularity'),
                new OA\Property(property: 'update_all', type: 'integer', enum: [0, 1]),
                new OA\Property(property: 'model_id', type: 'integer', nullable: true),
                new OA\Property(property: 'model_type', type: 'string', nullable: true, enum: ['topic', 'camp', 'statement']),
                new OA\Property(property: 'job_type', type: 'string', nullable: true, enum: ['live-time-job']),
                new OA\Property(property: 'event_type', type: 'string', nullable: true),
                new OA\Property(property: 'pre_LiveId', type: 'string', nullable: true),
                new OA\Property(property: 'camp_num', type: 'integer', minimum: 1),
                new OA\Property(property: 'exclude_bots', type: 'boolean'),
            ]
        )),
        responses: [
            new OA\Response(response: 200, description: 'TreeResource: 200 "Success", 404 "Tree not found" or 401 "Unauthorized" in status_code', content: new OA\JsonContent(ref: '#/components/schemas/V1Envelope')),
            new OA\Response(response: 401, ref: '#/components/responses/V1Unauthorized'),
            new OA\Response(response: 404, description: 'Topic not found (validation)', content: new OA\JsonContent(ref: '#/components/schemas/V1TreeValidationError')),
            new OA\Response(response: 422, ref: '#/components/responses/V1TreeValidationError'),
            new OA\Response(response: 500, ref: '#/components/responses/V1ServerError'),
        ]
    )]
    public function store(): void
    {
    }

    #[OA\Post(
        path: '/v1/tree/remove-sandbox-tree',
        operationId: 'v1TreeRemoveSandbox',
        summary: 'Remove cached trees for the given topics (TopicController::removeCacheSpecificTopics)',
        security: [['serviceApiToken' => []], ['passportBearer' => []]],
        tags: ['Tree'],
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(
            required: ['topic_numbers'],
            properties: [
                new OA\Property(property: 'topic_numbers', type: 'array', items: new OA\Items(type: 'integer'), example: [88]),
            ]
        )),
        responses: [
            new OA\Response(response: 200, description: 'Tree and Timeline cache removed for requested topics', content: new OA\JsonContent(properties: [
                new OA\Property(property: 'status_code', type: 'integer', example: 200),
                new OA\Property(property: 'message', type: 'string'),
            ])),
            new OA\Response(response: 401, ref: '#/components/responses/V1Unauthorized'),
            new OA\Response(response: 404, description: 'Nothing to remove; same {status_code, message} body'),
            new OA\Response(response: 422, ref: '#/components/responses/V1LaravelValidationError'),
            new OA\Response(response: 500, description: 'Removal failed; same {status_code, message} body'),
        ]
    )]
    public function removeSandboxTree(): void
    {
    }

    #[OA\Post(
        path: '/v1/tree/get',
        operationId: 'v1TreeGet',
        summary: 'Get a topic tree from MongoDB, computing it when missing (TreeController::find)',
        security: [],
        tags: ['Tree'],
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(
            required: ['topic_num', 'asofdate', 'algorithm'],
            properties: [
                new OA\Property(property: 'topic_num', type: 'integer', minimum: 1, example: 88),
                new OA\Property(property: 'asofdate', type: 'number', description: 'Unix timestamp', example: 1700000000),
                new OA\Property(property: 'algorithm', type: 'string', example: 'blind_popularity'),
                new OA\Property(property: 'asOf', type: 'string', description: '"default" or "review" use the current time; any other value uses asofdate', example: 'default'),
                new OA\Property(property: 'update_all', type: 'integer', enum: [0, 1]),
                new OA\Property(property: 'camp_num', type: 'integer', minimum: 1),
                new OA\Property(property: 'fetch_topic_history', type: 'integer', enum: [0, 1]),
                new OA\Property(property: 'current_user', type: 'string', nullable: true, description: 'Email of the viewing user; marks their own support', example: 'user@example.com'),
                new OA\Property(property: 'exclude_bots', type: 'boolean', description: 'Scores without bot support'),
            ]
        )),
        responses: [
            new OA\Response(response: 200, description: 'TreeResource: data is a list with one tree keyed by camp number; status_code 404 "Tree not found" when empty', content: new OA\JsonContent(ref: '#/components/schemas/V1Envelope')),
            new OA\Response(response: 404, description: 'Topic not found (validation)', content: new OA\JsonContent(ref: '#/components/schemas/V1TreeValidationError')),
            new OA\Response(response: 422, ref: '#/components/responses/V1TreeValidationError'),
            new OA\Response(response: 500, ref: '#/components/responses/V1ServerError'),
        ]
    )]
    public function get(): void
    {
    }

    #[OA\Get(
        path: '/v1/tree/all',
        operationId: 'v1TreeAll',
        summary: 'Recompute every topic tree (runs tree:all synchronously). Public and expensive.',
        security: [],
        tags: ['Tree'],
        responses: [
            new OA\Response(response: 200, description: 'Done', content: new OA\JsonContent(ref: '#/components/schemas/V1Message', example: ['message' => 'All topic trees generated successfully.'])),
        ]
    )]
    public function all(): void
    {
    }
}
