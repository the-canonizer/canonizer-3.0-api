<?php

namespace App\Swagger\V1;

use OpenApi\Attributes as OA;

/**
 * OpenAPI root for the v1 tree/topic/timeline routes (merged from canonizer-service).
 *
 * Written with PHP 8 attributes: docblock @OA annotations need doctrine/annotations, which is not installed.
 * Regenerate the published file with:
 *   php vendor/bin/openapi app/Swagger/V1 -o public/canonizer_service.json
 * tests/OpenApiV1SpecTest.php fails when the published file is stale.
 */
#[OA\OpenApi(
    openapi: '3.0.0',
    info: new OA\Info(
        version: '1.0.0',
        title: 'Canonizer API – v1 tree/topic/timeline',
        description: 'Tree, topic and timeline endpoints. Store routes accept either the service X-Api-Token or a Passport bearer token.'
    ),
    servers: [new OA\Server(url: '/api')],
    tags: [
        new OA\Tag(name: 'Tree'),
        new OA\Tag(name: 'Topic'),
        new OA\Tag(name: 'Timeline'),
    ]
)]
#[OA\Components(
    securitySchemes: [
        new OA\SecurityScheme(securityScheme: 'serviceApiToken', type: 'apiKey', in: 'header', name: 'X-Api-Token', description: 'Shared service token (config services.canonizer.api_token). Rejected when the token is not configured.'),
        new OA\SecurityScheme(securityScheme: 'passportBearer', type: 'http', scheme: 'bearer', description: 'Laravel Passport access token.'),
    ],
    schemas: [
        new OA\Schema(schema: 'V1Envelope', type: 'object', properties: [
            new OA\Property(property: 'status_code', type: 'integer', example: 200),
            new OA\Property(property: 'message', type: 'string', example: 'Success'),
            new OA\Property(property: 'data', nullable: true),
            new OA\Property(property: 'error', nullable: true),
        ]),
        new OA\Schema(schema: 'V1Message', type: 'object', properties: [
            new OA\Property(property: 'message', type: 'string'),
        ]),
        new OA\Schema(schema: 'V1Exception', description: 'UtilHelper::exceptionResponse', type: 'object', properties: [
            new OA\Property(property: 'error_code', type: 'integer'),
            new OA\Property(property: 'message', type: 'string'),
            new OA\Property(property: 'data', nullable: true, example: null),
            new OA\Property(property: 'error', type: 'object', properties: [
                new OA\Property(property: 'message', type: 'string'),
                new OA\Property(property: 'errorTraced', type: 'array', items: new OA\Items()),
            ]),
        ]),
        new OA\Schema(schema: 'V1TreeValidationError', description: 'TreeStoreRequest::failedValidation (422, or 404 when the topic does not exist)', type: 'object', properties: [
            new OA\Property(property: 'code', type: 'integer', example: 422),
            new OA\Property(property: 'message', type: 'string', example: 'The given data was invalid.'),
            new OA\Property(property: 'errors', type: 'object', additionalProperties: new OA\AdditionalProperties(type: 'array', items: new OA\Items(type: 'string'))),
            new OA\Property(property: 'data', nullable: true, example: null),
            new OA\Property(property: 'success', type: 'boolean', example: false),
        ]),
        new OA\Schema(schema: 'V1LaravelValidationError', description: 'Default Laravel validation response', type: 'object', properties: [
            new OA\Property(property: 'message', type: 'string'),
            new OA\Property(property: 'errors', type: 'object', additionalProperties: new OA\AdditionalProperties(type: 'array', items: new OA\Items(type: 'string'))),
        ]),
    ],
    responses: [
        new OA\Response(response: 'V1Timeline', description: 'TimelineResource: status_code 200 with data {topic_name, timeline[] sorted by as_of_date, ...}, or status_code 404 "Topic Timeline not found" with data []', content: new OA\JsonContent(properties: [
            new OA\Property(property: 'status_code', type: 'integer', example: 200),
            new OA\Property(property: 'code', type: 'integer', example: 200),
            new OA\Property(property: 'success', type: 'boolean', example: true),
            new OA\Property(property: 'message', type: 'string', example: 'Success'),
            new OA\Property(property: 'error', nullable: true, example: null),
            new OA\Property(property: 'data', type: 'object', properties: [
                new OA\Property(property: 'topic_name', type: 'string', nullable: true),
                new OA\Property(property: 'timeline', type: 'array', items: new OA\Items(type: 'object')),
            ]),
        ])),
        new OA\Response(response: 'V1Unauthorized', description: 'Neither a valid X-Api-Token nor a Passport token', content: new OA\JsonContent(ref: '#/components/schemas/V1Message', example: ['message' => 'Unauthenticated.'])),
        new OA\Response(response: 'V1ServerError', description: 'Unhandled exception', content: new OA\JsonContent(ref: '#/components/schemas/V1Exception')),
        new OA\Response(response: 'V1TreeValidationError', description: 'Validation failed', content: new OA\JsonContent(ref: '#/components/schemas/V1TreeValidationError')),
        new OA\Response(response: 'V1LaravelValidationError', description: 'Validation failed', content: new OA\JsonContent(ref: '#/components/schemas/V1LaravelValidationError')),
    ]
)]
class ServiceOpenApiSpec
{
}
