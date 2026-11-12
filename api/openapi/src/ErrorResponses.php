<?php

namespace Prodmee\OpenApi;

use Dedoc\Scramble\Support\Generator\Response;
use Dedoc\Scramble\Support\Generator\Schema;
use Dedoc\Scramble\Support\Generator\Types\ArrayType;
use Dedoc\Scramble\Support\Generator\Types\ObjectType;
use Dedoc\Scramble\Support\Generator\Types\StringType;

/**
 * The error envelope from 04-API-DESIGN.md, as OpenAPI responses (P1-01, P4 = A):
 *   {"error": {"code": "<code>", "message": "…", "fields"?: {"field": ["…"]}}}
 *
 * Dev-only (Scramble is a dev dependency): lives under openapi/src, autoload-dev, never in the
 * production image.
 */
final class ErrorResponses
{
    /**
     * @param  list<string>  $codes
     * @param  bool  $fieldsRequired  false when some of the codes come without `fields`
     */
    public static function make(int $status, string $description, array $codes, bool $withFields = false, bool $fieldsRequired = true): Response
    {
        $code = new StringType;
        $code->enum($codes);
        $code->setDescription('Stable machine-readable error code.');

        $message = new StringType;
        $message->setDescription('Human-readable message in the request language.');

        $error = new ObjectType;
        $error->addProperty('code', $code);
        $error->addProperty('message', $message);
        $required = ['code', 'message'];

        if ($withFields) {
            $messages = new ArrayType;
            $messages->setItems(new StringType);
            $fields = new ObjectType;
            $fields->additionalProperties($messages);
            $fields->setDescription('Messages per invalid field.');
            $error->addProperty('fields', $fields);
            if ($fieldsRequired) {
                $required[] = 'fields';
            }
        }
        $error->setRequired($required);

        $body = new ObjectType;
        $body->addProperty('error', $error);
        $body->setRequired(['error']);

        $response = Response::make($status);
        $response->setDescription($description);
        $schema = Schema::fromType($body);
        assert($schema instanceof Schema);
        $response->setContent('application/json', $schema);

        return $response;
    }
}
