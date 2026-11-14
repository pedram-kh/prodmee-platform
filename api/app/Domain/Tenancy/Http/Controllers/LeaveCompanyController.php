<?php

namespace App\Domain\Tenancy\Http\Controllers;

use App\Domain\Tenancy\Actions\LeaveCompany;
use App\Domain\Tenancy\Exceptions\LastOwner;
use App\Http\Controllers\Controller;
use App\Support\Api\Attributes\ApiErrors;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** Leave the current company (P1-07, D6; TD-022). The last active owner cannot leave. */
final class LeaveCompanyController extends Controller
{
    #[ApiErrors(LastOwner::class)]
    public function __invoke(Request $request, LeaveCompany $leave): Response
    {
        $me = $request->user()?->getAuthIdentifier();
        $leave(is_string($me) ? $me : '');

        return response()->noContent();
    }
}
