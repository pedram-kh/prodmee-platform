<?php

namespace App\Domain\Tenancy\Http\Controllers;

use App\Domain\Platform\Services\Activity;
use App\Domain\Platform\Services\ActivityEvent;
use App\Domain\Tenancy\Models\Company;
use App\Domain\Tenancy\Services\PartnerCodes;
use App\Http\Controllers\Controller;
use App\Support\Tenancy\CurrentCompany;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * The company's partner code (P2-02 half 2, D7, P5 = A): owners and admins see it and give it to a
 * company that wants to co-produce with them; rotating it makes the old one stop working.
 */
final class PartnerCodeController extends Controller
{
    public function __construct(private readonly CurrentCompany $current, private readonly PartnerCodes $codes) {}

    /**
     * The code, or null before one is made.
     */
    public function show(): JsonResponse
    {
        Gate::authorize('update', $this->company());

        return response()->json(['data' => ['code' => $this->codes->current()]]);
    }

    /**
     * Make the code, or replace it with a new one (the old code stops working; invitations already
     * made stay).
     */
    public function rotate(Request $request, Activity $activity): JsonResponse
    {
        Gate::authorize('update', $this->company());
        $actorId = $request->user()?->getAuthIdentifier();
        assert(is_string($actorId));
        $code = DB::transaction(function () use ($actorId, $activity): string {
            $code = $this->codes->rotate($actorId);
            $activity->company(ActivityEvent::CompanyPartnerCodeRotated, $actorId, 'company', $this->current->require());

            return $code;
        });

        return response()->json(['data' => ['code' => $code]]);
    }

    private function company(): Company
    {
        return Company::query()->findOrFail($this->current->require());
    }
}
