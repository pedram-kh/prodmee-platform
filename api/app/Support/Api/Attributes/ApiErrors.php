<?php

namespace App\Support\Api\Attributes;

use App\Support\Api\ApiError;
use Attribute;

/**
 * Declares the domain errors (ApiError subclasses) a controller action can answer with, so the
 * OpenAPI spec documents their codes next to any other error with the same status (P1-01).
 */
#[Attribute(Attribute::TARGET_METHOD)]
final class ApiErrors
{
    /** @var list<class-string<ApiError>> */
    public readonly array $errors;

    /**
     * @param  class-string<ApiError>  ...$errors
     */
    public function __construct(string ...$errors)
    {
        $this->errors = array_values($errors);
    }
}
