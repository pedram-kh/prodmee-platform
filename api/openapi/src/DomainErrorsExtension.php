<?php

namespace Prodmee\OpenApi;

use App\Support\Api\ApiError;
use App\Support\Api\Attributes\ApiErrors;
use Dedoc\Scramble\Extensions\OperationExtension;
use Dedoc\Scramble\Support\Generator\Operation;
use Dedoc\Scramble\Support\Generator\Reference;
use Dedoc\Scramble\Support\Generator\Response;
use Dedoc\Scramble\Support\RouteInfo;

/**
 * Documents the domain errors declared with #[ApiErrors(...)] on a controller action. OpenAPI has
 * one response per status, so a domain error that shares a status with another documented error
 * (for example 422 invalid_code next to 422 validation_failed) is merged into one response that
 * lists every code (P1-01).
 */
final class DomainErrorsExtension extends OperationExtension
{
    public function handle(Operation $operation, RouteInfo $routeInfo): void
    {
        $method = $routeInfo->reflectionMethod();
        if ($method === null) {
            return;
        }

        foreach ($method->getAttributes(ApiErrors::class) as $attribute) {
            foreach ($attribute->newInstance()->errors as $errorClass) {
                $this->document($operation, $errorClass);
            }
        }
    }

    /**
     * @param  class-string<ApiError>  $errorClass
     */
    private function document(Operation $operation, string $errorClass): void
    {
        $code = defined("$errorClass::CODE") ? constant("$errorClass::CODE") : null;
        $status = defined("$errorClass::STATUS") ? constant("$errorClass::STATUS") : null;
        $description = defined("$errorClass::DESCRIPTION") ? constant("$errorClass::DESCRIPTION") : null;
        if (! is_string($code) || ! is_int($status)) {
            return;
        }

        $codes = [$code];
        $withFields = false;
        $descriptions = [is_string($description) ? $description : $code];
        $kept = [];

        foreach ($operation->responses ?? [] as $existing) {
            $resolved = $existing instanceof Reference
                ? $this->openApiTransformer->getComponents()->get($existing)
                : $existing;

            if ($resolved instanceof Response && (int) $resolved->code === $status) {
                // Merge: the only shared status today is 422 with validation_failed (+ fields).
                if ($status === 422) {
                    array_unshift($codes, 'validation_failed');
                    array_unshift($descriptions, 'Validation failed');
                    $withFields = true;
                }

                continue;
            }

            $kept[] = $existing;
        }

        $operation->responses = $kept;
        $operation->addResponse(ErrorResponses::make(
            $status,
            implode('; or ', $descriptions),
            array_values(array_unique($codes)),
            $withFields,
            fieldsRequired: false,
        ));
    }
}
