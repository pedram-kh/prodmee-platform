<?php

namespace Prodmee\OpenApi;

use Dedoc\Scramble\Support\Generator\Response;
use Dedoc\Scramble\Support\Type\ObjectType;
use Illuminate\Database\Eloquent\ModelNotFoundException;

final class ModelNotFoundEnvelopeExtension extends EnvelopeExceptionExtension
{
    protected function exceptionClass(): string
    {
        return ModelNotFoundException::class;
    }

    protected function response(ObjectType $type): Response
    {
        return ErrorResponses::make(404, 'Not found, or not visible', ['not_found']);
    }
}
