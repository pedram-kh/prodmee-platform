<?php

namespace App\Domain\Platform\Services;

use Illuminate\Support\Facades\Log;
use Laravel\Pennant\Feature;
use Throwable;

/**
 * Reading and setting the registered feature flags (P1-05, D7). Global flags are read with
 * Pennant's global scope; company flags with the scope "company:<id>".
 */
final class Flags
{
    /** @return array<string, array{scope: 'global'|'company', default_on_in: list<string>}> */
    public static function registered(): array
    {
        /** @var array<string, array{scope: 'global'|'company', default_on_in: list<string>}> */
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

    public function active(string $flag, ?string $companyId = null): bool
    {
        return Feature::for(self::scope($companyId))->active($flag);
    }

    public function set(string $flag, bool $on, ?string $companyId = null): bool
    {
        $scoped = Feature::for(self::scope($companyId));
        $on ? $scoped->activate($flag) : $scoped->deactivate($flag);
        Feature::flushCache();

        return $this->active($flag, $companyId);
    }

    public static function scope(?string $companyId): ?string
    {
        return $companyId === null ? null : 'company:'.$companyId;
    }
}
