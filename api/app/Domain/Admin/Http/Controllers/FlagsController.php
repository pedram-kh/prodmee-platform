<?php

namespace App\Domain\Admin\Http\Controllers;

use App\Domain\Admin\Http\Requests\SwitchFlagRequest;
use App\Domain\Platform\Services\Flags;
use App\Domain\Platform\Services\FlagSwitcher;
use App\Domain\Tenancy\Services\AdminCompanies;
use App\Domain\Tenancy\Services\Companies;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Feature flags (P1-07, D4): every registered flag, its global value or its companies' own values,
 * and switching one with a read-back (as `feature:set`, which stays).
 */
final class FlagsController extends Controller
{
    /**
     * Every registered flag. A company flag lists every company with its value (`companies`, as the
     * company's page shows it, so it can be switched from either place; walk F7) and the companies
     * that have their own stored value (`overrides`).
     *
     * @response array{data: list<array{flag: string, scope: string, globalValue: bool|null, overrides: list<array{companyId: string, companyName: string|null, value: bool}>, companies: list<array{companyId: string, companyName: string, value: bool}>}>}
     */
    public function index(Flags $flags, Companies $companies): JsonResponse
    {
        $overview = $flags->overview();
        $all = $companies->ids();
        $names = $companies->names($all);

        return response()->json(['data' => array_map(function (array $flag) use ($flags, $all, $names): array {
            // CH-012: a `global_company` flag lists each company's own setting (true: follows the global value).
            $values = $flag['scope'] !== 'global' ? $flags->values($flag['flag'], $all) : [];

            return [
                ...$flag,
                'overrides' => array_map(fn (array $o): array => [...$o, 'companyName' => $names[$o['companyId']] ?? null], $flag['overrides']),
                'companies' => array_map(fn (string $id): array => ['companyId' => $id, 'companyName' => $names[$id] ?? $id, 'value' => $values[$id]], array_keys($values)),
            ];
        }, $overview)]);
    }

    /**
     * Turn a flag on or off (globally, or for one company with `companyId`); answers with the value
     * before and the value read back after. Needs a fresh second factor.
     *
     * @response array{data: array{flag: string, companyId: string|null, from: bool, to: bool}}
     */
    public function update(SwitchFlagRequest $request, string $flag, FlagSwitcher $switcher, AdminCompanies $companies): JsonResponse
    {
        $definition = Flags::registered()[$flag] ?? throw new NotFoundHttpException;
        $companyId = $request->companyId();
        if ($definition['scope'] !== 'global_company' && ($definition['scope'] === 'company') !== ($companyId !== null)) {
            throw ValidationException::withMessages(['companyId' => [__('validation.flag_scope')]]);
        }
        if ($companyId !== null && $companies->find($companyId) === null) {
            throw new NotFoundHttpException;
        }
        $id = $request->user()?->getAuthIdentifier();
        $result = $switcher->switch($flag, $request->value(), $companyId, is_string($id) ? $id : '');

        return response()->json(['data' => ['flag' => $flag, 'companyId' => $companyId, ...$result]]);
    }
}
