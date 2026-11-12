<?php

namespace App\Domain\Tenancy\Actions;

use App\Domain\Tenancy\Models\Invitation;
use App\Support\Api\RateLimited;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Invitation sending limits (D5, P9 = A): 30 sends (creates plus resends) per company per hour, and
 * one resend per invitation per 10 minutes. Keyed by the company id after the membership check, so
 * nobody outside a company can spend its allowance.
 */
final class InvitationLimits
{
    public const PER_COMPANY_PER_HOUR = 30;

    public const RESEND_EVERY_MINUTES = 10;

    public function ensureCompanyMaySend(string $companyId): void
    {
        $key = self::companyKey($companyId);
        if (RateLimiter::tooManyAttempts($key, self::PER_COMPANY_PER_HOUR)) {
            self::refuse(RateLimiter::availableIn($key));
        }
    }

    public function countSend(string $companyId): void
    {
        RateLimiter::hit(self::companyKey($companyId), 3600);
    }

    public function ensureMayResend(Invitation $invitation): void
    {
        $next = $invitation->last_sent_at?->copy()->addMinutes(self::RESEND_EVERY_MINUTES);
        if ($next !== null && $next->isFuture()) {
            self::refuse((int) ceil(now()->diffInSeconds($next)));
        }
    }

    private static function companyKey(string $companyId): string
    {
        return 'invitations:company:'.$companyId;
    }

    private static function refuse(int $retryAfter): never
    {
        throw new RateLimited($retryAfter);
    }
}
