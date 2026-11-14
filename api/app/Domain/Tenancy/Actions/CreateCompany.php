<?php

namespace App\Domain\Tenancy\Actions;

use App\Domain\Identity\Services\AccountRef;
use App\Domain\Platform\Services\Activity;
use App\Domain\Platform\Services\ActivityEvent;
use App\Domain\Platform\Services\Notifications;
use App\Domain\Platform\Services\NotificationType;
use App\Domain\Tenancy\Enums\CompanyRole;
use App\Domain\Tenancy\Enums\MembershipStatus;
use App\Domain\Tenancy\Models\Company;
use App\Domain\Tenancy\Models\CompanySettings;
use App\Domain\Tenancy\Models\Membership;
use App\Support\Tenancy\CurrentCompany;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * A company with its first owner and default settings, in one transaction (P1-02, extracted from
 * `company:create` in P1-07 so the console and the command share it). Inside the new company
 * (setter S6): the owner's membership, the settings, `company.created`, and the owner's
 * `added_to_company` notification (its email is the "your company is ready" mail, P11 = A). When a
 * platform admin creates it, `company.created` is also recorded on the platform.
 */
final class CreateCompany
{
    public function __construct(
        private readonly CurrentCompany $current,
        private readonly Activity $activity,
        private readonly Notifications $notifications,
    ) {}

    public function __invoke(string $name, AccountRef $owner, ?string $actorId = null): Company
    {
        $company = DB::transaction(function () use ($name, $owner, $actorId): Company {
            $company = Company::query()->create(['name' => $name, 'slug' => self::uniqueSlug($name), 'created_by' => $owner->id]);

            $this->current->runAs($company->id, function () use ($owner, $company, $actorId): void {
                Membership::query()->create([
                    'user_id' => $owner->id,
                    'role' => CompanyRole::Owner,
                    'status' => MembershipStatus::Active,
                ]);
                CompanySettings::query()->create([]);
                $this->activity->company(ActivityEvent::CompanyCreated, $actorId, 'user', $owner->id);
                $this->notifications->notify(NotificationType::AddedToCompany, $owner->id, $actorId, $company->id, ['role' => 'owner']);
            });
            if ($actorId !== null) {
                $this->activity->platform(ActivityEvent::CompanyCreated, $actorId, 'company', $company->id);
            }

            return $company;
        });

        Log::info('company.created', ['company_id' => $company->id, 'owner_id' => $owner->id, 'actor_id' => $actorId]);

        return $company;
    }

    public static function uniqueSlug(string $name): string
    {
        $base = Str::limit(Str::slug($name), 70, '') ?: 'company';
        $slug = $base;
        for ($n = 2; Company::query()->where('slug', $slug)->exists(); $n++) {
            $slug = $base.'-'.$n;
        }

        return $slug;
    }
}
