<?php

namespace Prodmee\OpenApi;

use Dedoc\Scramble\Support\Generator\Components;
use Dedoc\Scramble\Support\Generator\Operation;
use Dedoc\Scramble\Support\Generator\Reference;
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

    /**
     * The code Scramble's own inference documents for a status, so a merged response keeps it.
     */
    private const INFERRED = [
        401 => ['unauthenticated', 'Unauthenticated'],
        403 => ['forbidden', 'Forbidden by a policy'],
        404 => ['not_found', 'Not found (or not visible)'],
        422 => ['validation_failed', 'Validation failed'],
        429 => ['rate_limited', 'Too many requests (see Retry-After)'],
    ];

    /**
     * Replace the operation's response for $status with one listing $codes, plus the inferred code
     * of a response already documented for that status. 422 keeps `fields` (optional).
     *
     * @param  list<string>  $codes
     * @param  list<string>  $descriptions
     */
    public static function merge(Operation $operation, Components $components, int $status, array $codes, array $descriptions): void
    {
        $kept = [];
        $hadExisting = false;
        foreach ($operation->responses ?? [] as $existing) {
            $resolved = $existing instanceof Reference ? $components->get($existing) : $existing;
            if ($resolved instanceof Response && (int) $resolved->code === $status) {
                $hadExisting = true;

                continue;
            }
            $kept[] = $existing;
        }

        if ($hadExisting && isset(self::INFERRED[$status])) {
            array_unshift($codes, self::INFERRED[$status][0]);
            array_unshift($descriptions, self::INFERRED[$status][1]);
        }
        $codes = array_values(array_unique($codes));
        $descriptions = array_values(array_unique($descriptions));

        $operation->responses = $kept;
        $operation->addResponse(self::make($status, implode('; or ', $descriptions), $codes, in_array('validation_failed', $codes, true), fieldsRequired: false));
    }
}
