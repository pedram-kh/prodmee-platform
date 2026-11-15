<?php

namespace App\Domain\Tenancy\Http\Middleware;

use App\Domain\Tenancy\Enums\CompanyStatus;
use App\Domain\Tenancy\Enums\MembershipStatus;
use App\Domain\Tenancy\Exceptions\CompanyAccessDenied;
use App\Domain\Tenancy\Models\Membership;
use App\Support\Tenancy\CompanyScope;
use App\Support\Tenancy\CurrentCompany;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * Setter S1 and allowlist row X9 (tenancy.md): sets the current company from X-Company after
 * checking, on every request, that the signed-in user is an active member of an active company
 * (D3, D8). Runs before route-model binding (priority list in bootstrap/app.php).
 */
final class SetCurrentCompany
{
    public const HEADER = 'X-Company';

    public function __construct(private readonly CurrentCompany $current) {}

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $companyId = $request->header(self::HEADER);
        $user = $request->user();

        if (! is_string($companyId) || $companyId === '') {
            $this->deny('missing');
        }
        // A malformed value never reaches the database (the P1-01 findToken lesson).
        if (! Str::isUuid($companyId)) {
            $this->deny('malformed');
        }
        if ($user === null) {
            $this->deny('no_user');
        }

        // X9: the one query that runs before there is a current company.
        $membership = Membership::query()
            ->withoutGlobalScope(CompanyScope::class)
            ->where('company_id', strtolower($companyId))
            ->where('user_id', $user->getAuthIdentifier())
            ->with('company:id,status')
            ->first();

        if ($membership === null) {
            $this->deny('not_member');
        }
        if ($membership->status !== MembershipStatus::Active) {
            $this->deny('membership_'.$membership->status->value);
        }
        if ($membership->company?->status !== CompanyStatus::Active) {
            $this->deny('company_suspended');
        }

        $this->current->enterAsMember($membership->company_id, $membership->id, $membership->role->value, $membership->user_id);
        Context::add('company_id', $membership->company_id);

        try {
            return $next($request);
        } finally {
            $this->current->clear();
            Context::forget('company_id');
        }
    }

    private function deny(string $reason): never
    {
        Log::info('company.access.denied', ['reason' => $reason]);

        throw new CompanyAccessDenied($reason);
    }
}
