<?php

namespace Prodmee\OpenApi;

use App\Support\Api\ApiError;
use Dedoc\Scramble\Support\Generator\Response;
use Dedoc\Scramble\Support\Type\ObjectType;

/**
 * Our own domain errors (App\Support\Api\ApiError subclasses) declare CODE, STATUS and DESCRIPTION
 * constants, so the spec shows their exact code.
 */
final class ApiErrorEnvelopeExtension extends EnvelopeExceptionExtension
{
    protected function exceptionClass(): string
    {
        return ApiError::class;
    }

    protected function response(ObjectType $type): Response
    {
        $class = $type->name;
        $code = defined("$class::CODE") ? constant("$class::CODE") : null;
        $status = defined("$class::STATUS") ? constant("$class::STATUS") : null;
        $description = defined("$class::DESCRIPTION") ? constant("$class::DESCRIPTION") : null;

        return ErrorResponses::make(
            is_int($status) ? $status : 400,
            is_string($description) ? $description : 'Error',
            [is_string($code) ? $code : 'error'],
        );
    }
}
