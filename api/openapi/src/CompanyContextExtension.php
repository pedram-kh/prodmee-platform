<?php

namespace Prodmee\OpenApi;

use Dedoc\Scramble\Extensions\OperationExtension;
use Dedoc\Scramble\Support\Generator\Operation;
use Dedoc\Scramble\Support\Generator\SecurityRequirement;
use Dedoc\Scramble\Support\RouteInfo;

/**
 * Routes behind the `company` middleware (P1-02, D3): they need the bearer token AND the
 * X-Company header (the `company` apiKey scheme, declared in AppServiceProvider), and answer
 * 403 company_access_denied for a header that does not name an active membership (P12 = A).
 *
 * A security scheme rather than a header parameter, so the generated client does not add an
 * argument to every function: web/src/api/http.ts sends the header (D9).
 */
final class CompanyContextExtension extends OperationExtension
{
    public function handle(Operation $operation, RouteInfo $routeInfo): void
    {
        if (! in_array('company', $routeInfo->route->gatherMiddleware(), true)) {
            return;
        }

        $operation->security = [new SecurityRequirement(['http' => [], 'company' => []])];
        ErrorResponses::merge(
            $operation,
            $this->openApiTransformer->getComponents(),
            403,
            ['company_access_denied'],
            ['X-Company is missing, malformed, or does not name an active membership in an active company'],
        );
    }
}
