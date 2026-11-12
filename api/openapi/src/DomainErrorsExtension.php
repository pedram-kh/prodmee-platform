<?php

namespace Prodmee\OpenApi;

use App\Support\Api\ApiError;
use App\Support\Api\Attributes\ApiErrors;
use Dedoc\Scramble\Extensions\OperationExtension;
use Dedoc\Scramble\Support\Generator\Operation;
use Dedoc\Scramble\Support\RouteInfo;

/**
 * Documents the domain errors declared with #[ApiErrors(...)] on a controller action. OpenAPI has
 * one response per status, so every code of one status is merged into one response, together with
 * the code of a response Scramble already inferred for that status (P1-01; generalised in P1-02,
 * where several 409 codes share one action).
 */
final class DomainErrorsExtension extends OperationExtension
{
    public function handle(Operation $operation, RouteInfo $routeInfo): void
    {
        $method = $routeInfo->reflectionMethod();
        if ($method === null) {
            return;
        }

        /** @var array<int, array{codes: list<string>, descriptions: list<string>}> $byStatus */
        $byStatus = [];
        foreach ($method->getAttributes(ApiErrors::class) as $attribute) {
            foreach ($attribute->newInstance()->errors as $errorClass) {
                [$status, $code, $description] = self::describe($errorClass);
                if ($status === null) {
                    continue;
                }
                $byStatus[$status]['codes'][] = $code;
                $byStatus[$status]['descriptions'][] = $description;
            }
        }

        foreach ($byStatus as $status => $group) {
            ErrorResponses::merge($operation, $this->openApiTransformer->getComponents(), $status, $group['codes'], $group['descriptions']);
        }
    }

    /**
     * @param  class-string<ApiError>  $errorClass
     * @return array{0: int|null, 1: string, 2: string}
     */
    private static function describe(string $errorClass): array
    {
        $code = defined("$errorClass::CODE") ? constant("$errorClass::CODE") : null;
        $status = defined("$errorClass::STATUS") ? constant("$errorClass::STATUS") : null;
        $description = defined("$errorClass::DESCRIPTION") ? constant("$errorClass::DESCRIPTION") : null;
        if (! is_string($code) || ! is_int($status)) {
            return [null, '', ''];
        }

        return [$status, $code, is_string($description) ? $description : $code];
    }
}
