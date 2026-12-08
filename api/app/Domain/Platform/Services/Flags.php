<?php

namespace App\Domain\Platform\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Laravel\Pennant\Feature;
use Throwable;

/**
 * Reading and setting the registered feature flags (P1-05, D7). Global flags are read with
 * Pennant's global scope; company flags with the scope "company:<id>".
 */
final class Flags
{
    /**
     * `global_company` (CH-012): one global value, and a company may be kept out (its own value off).
     * A company's value is the global value AND not kept out; its own value is read from the
     * `features` table directly, never resolved through Pennant (which would store a default and
     * freeze it as the company's own).
     *
     * @return array<string, array{scope: 'global'|'company'|'global_company', default_on_in: list<string>}>
     */
    public static function registered(): array
    {
        /** @var array<string, array{scope: 'global'|'company'|'global_company', default_on_in: list<string>}> */
        return config('prodmee.flags.flags', []);
    }

    /**
     * Whether outbound email may be sent. Fails safe (C1): if the flag cannot be read (the store is
     * down, any exception), the answer is false and the failure is logged.
     */
    public function mailOutbound(): bool
    {
        try {
            return Feature::for(null)->active('mail.outbound');
        } catch (Throwable $e) {
            Log::error('flags.read_failed', ['flag' => 'mail.outbound', 'exception' => $e::class]);

            return false;
        }
    }

    /** P4: writer self sign-up. Fails closed: a flag that cannot be read is off. */
    public function signupOpen(): bool
    {
        try {
            return Feature::for(null)->active('signup.open');
        } catch (Throwable $e) {
            Log::error('flags.read_failed', ['flag' => 'signup.open', 'exception' => $e::class]);

            return false;
        }
    }

    public function active(string $flag, ?string $companyId = null): bool
    {
        if ($companyId !== null && self::isGlobalCompany($flag)) {
            return Feature::for(null)->active($flag) && ! $this->keptOut($flag, $companyId);
        }

        return Feature::for(self::scope($companyId))->active($flag);
    }

    /**
     * The value a switch sets and reads back: for a company and a `global_company` flag, the
     * company's own setting (true = follows the global value, false = kept out); otherwise active().
     */
    public function setting(string $flag, ?string $companyId = null): bool
    {
        if ($companyId !== null && self::isGlobalCompany($flag)) {
            return ! $this->keptOut($flag, $companyId);
        }

        return $this->active($flag, $companyId);
    }

    /** CH-012: a `global_company` flag, whose company value is global AND not kept out. */
    public static function isGlobalCompany(string $flag): bool
    {
        return (self::registered()[$flag]['scope'] ?? null) === 'global_company';
    }

    /** CH-012: whether the company's own value of a `global_company` flag is off (kept out). */
    public function keptOut(string $flag, string $companyId): bool
    {
        $value = DB::table('features')->where('name', $flag)->where('scope', self::scope($companyId))->value('value');

        return is_string($value) && json_decode($value) === false;
    }

    /**
     * A company flag's value for each company, read as `active()` reads it (Pennant: the company's
     * own value, or the default), loaded in one go (walk F7: the Flags tab lists every company with
     * its switch, and shows what the company page shows).
     *
     * @param  list<string>  $companyIds
     * @return array<string, bool> company id => value
     */
    public function values(string $flag, array $companyIds): array
    {
        if ($companyIds === []) {
            return [];
        }
        if (! self::isGlobalCompany($flag)) {
            $scopes = array_map(fn (string $id): string => (string) self::scope($id), $companyIds);
            Feature::for($scopes)->loadMissing([$flag]);
        }
        $values = [];
        foreach ($companyIds as $id) {
            $values[$id] = $this->setting($flag, $id);
        }

        return $values;
    }

    public function set(string $flag, bool $on, ?string $companyId = null): bool
    {
        if ($companyId !== null && self::isGlobalCompany($flag)) {
            // CH-012 (P1 = C): on = follow the global value (no own value); off = kept out.
            $scoped = Feature::for(self::scope($companyId));
            $on ? $scoped->forget($flag) : $scoped->deactivate($flag);
            Feature::flushCache();

            return $this->setting($flag, $companyId);
        }
        $scoped = Feature::for(self::scope($companyId));
        $on ? $scoped->activate($flag) : $scoped->deactivate($flag);
        Feature::flushCache();

        return $this->active($flag, $companyId);
    }

    /**
     * Every registered flag for the admin console (P1-07, D4): its scope, the global value (global
     * flags), and the companies that have their own value (company flags). Read from Pennant's
     * `features` table, a platform table; a company override is a row whose scope names the
     * company.
     *
     * @return list<array{flag: string, scope: string, globalValue: bool|null, overrides: list<array{companyId: string, value: bool}>}>
     */
    public function overview(?string $companyId = null): array
    {
        $out = [];
        foreach (self::registered() as $flag => $definition) {
            $overrides = [];
            if ($definition['scope'] !== 'global') {
                $rows = DB::table('features')->where('name', $flag)->where('scope', 'like', 'company:%')
                    ->when($companyId !== null, fn ($q) => $q->where('scope', 'company:'.$companyId))
                    ->get(['scope', 'value']);
                foreach ($rows as $row) {
                    $scope = is_string($row->scope ?? null) ? $row->scope : '';
                    $overrides[] = ['companyId' => substr($scope, strlen('company:')), 'value' => json_decode(is_string($row->value ?? null) ? $row->value : 'false') === true];
                }
            }
            $out[] = [
                'flag' => $flag,
                'scope' => $definition['scope'],
                'globalValue' => $definition['scope'] !== 'company' ? $this->active($flag) : null,
                'overrides' => $overrides,
            ];
        }

        return $out;
    }

    public static function scope(?string $companyId): ?string
    {
        return $companyId === null ? null : 'company:'.$companyId;
    }
}
