<?php

namespace App\Domain\Platform\Http\Controllers;

use App\Domain\Platform\Services\StorageQuota;
use App\Http\Controllers\Controller;
use App\Support\Tenancy\CurrentCompany;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\JsonResponse;

/**
 * The company's storage (P2-05, D-B6, C5): what it uses against its quota, and what deleted files will
 * free and on which day files:prune removes them. Owners and admins of the current company.
 */
final class StorageController extends Controller
{
    /**
     * @response array{data: array{usedBytes: int, quotaBytes: int, freeing: list<array{on: string, bytes: int}>}}
     */
    public function __invoke(CurrentCompany $current, StorageQuota $quota): JsonResponse
    {
        if (! in_array($current->role(), ['owner', 'admin'], true)) {
            throw new AuthorizationException;
        }

        return response()->json(['data' => [
            'usedBytes' => $quota->usedBytes(),
            'quotaBytes' => $quota->quotaBytes(),
            'freeing' => $quota->freeing(),
        ]]);
    }
}
