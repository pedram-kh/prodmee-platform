<?php

namespace App\Domain\Sicala\Http\Controllers;

use App\Domain\Platform\Services\Activity;
use App\Domain\Platform\Services\ActivityEvent;
use App\Domain\Sicala\Http\Requests\SetApiKeyRequest;
use App\Domain\Sicala\Models\CompanyApiKey;
use App\Domain\Sicala\Support\ScopeResolver;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

/**
 * A company's own Anthropic key (P1-06, D10; P11 = A: owners only). Write-only: the key is never
 * returned, only its last four characters. Setting or removing it is recorded in the company's
 * activity, without any key material (C3).
 */
final class CompanyKeyController extends Controller
{
    public function __construct(private readonly ScopeResolver $scopes, private readonly Activity $activity) {}

    /**
     * Set or replace the company's own Anthropic key (owners only). Its usage no longer counts
     * toward the platform cap.
     *
     * @response array{data: array{last4: string, updatedAt: string}}
     */
    public function update(SetApiKeyRequest $request): JsonResponse
    {
        $scope = $this->scopes->scope($request);
        $this->ownersOnly($scope->role);
        $key = $request->key();

        $row = DB::transaction(function () use ($scope, $key): CompanyApiKey {
            $row = CompanyApiKey::query()->where('provider', 'anthropic')->first() ?? new CompanyApiKey(['provider' => 'anthropic']);
            $row->fill(['key_encrypted' => $key, 'last4' => substr($key, -4), 'created_by' => $scope->userId]);
            $row->save();
            $this->activity->company(ActivityEvent::CompanyAiKeySet, $scope->userId, 'company', $scope->companyId);

            return $row;
        });

        return response()->json(['data' => ['last4' => $row->last4, 'updatedAt' => $row->updated_at->toIso8601String()]]);
    }

    /**
     * Remove the company's own key; the platform key is used again (owners only).
     */
    public function destroy(Request $request): Response
    {
        $scope = $this->scopes->scope($request);
        $this->ownersOnly($scope->role);
        DB::transaction(function () use ($scope): void {
            $deleted = CompanyApiKey::query()->where('provider', 'anthropic')->delete();
            if ($deleted > 0) {
                $this->activity->company(ActivityEvent::CompanyAiKeyRemoved, $scope->userId, 'company', $scope->companyId);
            }
        });

        return response()->noContent();
    }

    /**
     * Whether the company has its own key, and its last four characters (owners and admins).
     *
     * @response array{data: array{set: bool, last4: string|null, updatedAt: string|null}}
     */
    public function show(Request $request): JsonResponse
    {
        $scope = $this->scopes->scope($request);
        if ($scope->role !== 'owner' && $scope->role !== 'admin') {
            throw new AccessDeniedHttpException;
        }
        $row = CompanyApiKey::query()->where('provider', 'anthropic')->first();

        return response()->json(['data' => ['set' => $row !== null, 'last4' => $row?->last4, 'updatedAt' => $row?->updated_at->toIso8601String()]]);
    }

    private function ownersOnly(?string $role): void
    {
        if ($role !== 'owner') {
            throw new AccessDeniedHttpException;
        }
    }
}
