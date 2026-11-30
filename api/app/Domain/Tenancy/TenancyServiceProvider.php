<?php

namespace App\Domain\Tenancy;

use App\Domain\Platform\Services\Files;
use App\Domain\Tenancy\Actions\CompanyLogo;
use App\Domain\Tenancy\Console\AddMemberCommand;
use App\Domain\Tenancy\Console\CreateCompanyCommand;
use App\Domain\Tenancy\Models\Company;
use App\Domain\Tenancy\Models\Group;
use App\Domain\Tenancy\Models\Invitation;
use App\Domain\Tenancy\Models\Membership;
use App\Domain\Tenancy\Policies\CompanyPolicy;
use App\Domain\Tenancy\Policies\GroupPolicy;
use App\Domain\Tenancy\Policies\InvitationPolicy;
use App\Domain\Tenancy\Policies\MembershipPolicy;
use App\Domain\Tenancy\Sicala\Tools\InviteMember;
use App\Domain\Tenancy\Sicala\Tools\ListTeamMembers;
use App\Support\Tenancy\CurrentCompany;
use App\Support\Tenancy\WithCompany;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

/**
 * Tenancy wiring (P1-02): the current-company context, the job pipe, policies, limits, commands.
 * The `company` middleware alias and its priority are in bootstrap/app.php.
 */
class TenancyServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Scoped: forgotten by the queue worker before every job (inventory I2).
        $this->app->scoped(CurrentCompany::class);
        // Sícala tools this domain owns (P1-06, D3, C6).
        $this->app->tag([ListTeamMembers::class, InviteMember::class], 'sicala.tools');
    }

    public function boot(): void
    {
        // Setter S2: every job runs in its own declared company, or explicitly in none.
        Bus::pipeThrough([WithCompany::class]);

        // Policies only; no role checks in controllers (D4, STANDARDS §3.3).
        Gate::policy(Company::class, CompanyPolicy::class);
        Gate::policy(Membership::class, MembershipPolicy::class);
        Gate::policy(Invitation::class, InvitationPolicy::class);
        Gate::policy(Group::class, GroupPolicy::class);

        // The company logo (P1-04): set when an upload is ready; never pruned while in use (C2).
        $files = $this->app->make(Files::class);
        $files->onReady(CompanyLogo::COLLECTION, fn (string $fileId, string $companyId, ?string $uploadedBy) => $this->app->make(CompanyLogo::class)->ready($fileId, $companyId, $uploadedBy));
        $files->referencedBy(CompanyLogo::COLLECTION, fn (array $fileIds) => $this->app->make(CompanyLogo::class)->inUse($fileIds));

        if ($this->app->runningInConsole()) {
            $this->commands([CreateCompanyCommand::class, AddMemberCommand::class]);
        }
    }
}
