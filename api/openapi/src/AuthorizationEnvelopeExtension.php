<?php

namespace Prodmee\OpenApi;

use Dedoc\Scramble\Support\Generator\Response;
use Dedoc\Scramble\Support\Type\ObjectType;
use Illuminate\Auth\Access\AuthorizationException;

final class AuthorizationEnvelopeExtension extends EnvelopeExceptionExtension
{
    protected function exceptionClass(): string
    {
        return AuthorizationException::class;
    }

    protected function response(ObjectType $type): Response
    {
        return ErrorResponses::make(403, 'Not allowed', ['forbidden']);
    }
}
