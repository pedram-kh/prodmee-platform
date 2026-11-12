<?php

namespace Prodmee\OpenApi;

use Dedoc\Scramble\Support\Generator\Response;
use Dedoc\Scramble\Support\Type\ObjectType;
use Illuminate\Validation\ValidationException;

final class ValidationEnvelopeExtension extends EnvelopeExceptionExtension
{
    protected function exceptionClass(): string
    {
        return ValidationException::class;
    }

    protected function response(ObjectType $type): Response
    {
        return ErrorResponses::make(422, 'Validation failed', ['validation_failed'], withFields: true);
    }
}
