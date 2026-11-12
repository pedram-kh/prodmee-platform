<?php

namespace Prodmee\OpenApi;

use Dedoc\Scramble\Support\Generator\Response;
use Dedoc\Scramble\Support\Type\ObjectType;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

final class NotFoundHttpEnvelopeExtension extends EnvelopeExceptionExtension
{
    protected function exceptionClass(): string
    {
        return NotFoundHttpException::class;
    }

    protected function response(ObjectType $type): Response
    {
        return ErrorResponses::make(404, 'Not found, or not visible', ['not_found']);
    }
}
