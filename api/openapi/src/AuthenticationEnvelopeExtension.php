<?php

namespace Prodmee\OpenApi;

use Dedoc\Scramble\Support\Generator\Response;
use Dedoc\Scramble\Support\Type\ObjectType;
use Illuminate\Auth\AuthenticationException;

final class AuthenticationEnvelopeExtension extends EnvelopeExceptionExtension
{
    protected function exceptionClass(): string
    {
        return AuthenticationException::class;
    }

    protected function response(ObjectType $type): Response
    {
        return ErrorResponses::make(401, 'Missing, expired or revoked token', ['unauthenticated']);
    }
}
