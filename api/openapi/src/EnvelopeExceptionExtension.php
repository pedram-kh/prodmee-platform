<?php

namespace Prodmee\OpenApi;

use Dedoc\Scramble\Extensions\ExceptionToResponseExtension;
use Dedoc\Scramble\Support\Generator\Reference;
use Dedoc\Scramble\Support\Generator\Response;
use Dedoc\Scramble\Support\Type\ObjectType;
use Dedoc\Scramble\Support\Type\Type;
use Illuminate\Support\Str;

/**
 * Base for the extensions below: documents an exception as our error envelope and stores it as a
 * reusable component response. Registered after Scramble's defaults, so these win.
 */
abstract class EnvelopeExceptionExtension extends ExceptionToResponseExtension
{
    /** @return class-string */
    abstract protected function exceptionClass(): string;

    abstract protected function response(ObjectType $type): Response;

    public function shouldHandle(Type $type): bool
    {
        return $type instanceof ObjectType && $type->isInstanceOf($this->exceptionClass());
    }

    public function toResponse(Type $type): Response
    {
        assert($type instanceof ObjectType);

        return $this->response($type);
    }

    public function reference(ObjectType $type): Reference
    {
        return new Reference('responses', Str::start($type->name, '\\'), $this->components);
    }
}
