<?php

namespace App\Domain\Tenancy\Sicala\Tools;

use App\Domain\Identity\Services\Accounts;
use App\Domain\Identity\Services\Profiles;
use App\Domain\Sicala\Services\Tool;
use App\Domain\Sicala\Services\ToolContext;
use App\Domain\Sicala\Services\ToolRisk;
use App\Domain\Tenancy\Models\Membership;
use Illuminate\Support\Facades\Gate;

/**
 * The current company's team (P1-06, C6): searchable by name or email, paged. The member-list rule
 * applies: the Team page's own policy (MembershipPolicy::viewAny: owners, admins and members, not
 * externals) and its own query, inside the current company's scope (no other company is reachable).
 */
final class ListTeamMembers implements Tool
{
    public function __construct(private readonly Accounts $accounts, private readonly Profiles $profiles) {}

    public function name(): string
    {
        return 'list_team_members';
    }

    public function description(): string
    {
        return 'List the people in the current company: name, email, role (owner, admin, member, external), status of the membership (active, disabled), '
            .'accountDisabled (true when Prodmee disabled the person\'s account, so they cannot sign in anywhere) and headline. '
            .'Optionally filter by part of a name or email. Paged: pass the returned nextCursor to get the next page.';
    }

    public function schema(): array
    {
        return ['type' => 'object', 'additionalProperties' => false, 'properties' => [
            'query' => ['type' => 'string', 'maxLength' => 120, 'description' => 'Part of a name or email'],
            'limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 50],
            'cursor' => ['type' => 'string', 'maxLength' => 12],
        ]];
    }

    public function rules(): array
    {
        return [
            'query' => ['sometimes', 'nullable', 'string', 'max:120'],
            'limit' => ['sometimes', 'integer', 'min:1', 'max:50'],
            'cursor' => ['sometimes', 'nullable', 'string', 'regex:/^\d{1,6}$/'],
        ];
    }

    public function risk(): ToolRisk
    {
        return ToolRisk::Read;
    }

    public function doors(): array
    {
        return ['company'];
    }

    public function allowed(ToolContext $context): bool
    {
        return Gate::forUser($context->user)->allows('viewAny', Membership::class);
    }

    /** P2-06 (DC-2): nothing beyond allowed() and run()'s own checks for this tool. */
    public function authorize(array $arguments, ToolContext $context): ?string
    {
        return null;
    }

    public function summary(array $arguments, ToolContext $context): array
    {
        return [];
    }

    public function run(array $arguments, ToolContext $context): array
    {
        $memberships = array_values(Membership::query()->orderBy('created_at')->orderBy('id')->get()->all());
        $ids = array_map(fn (Membership $m): string => $m->user_id, $memberships);
        $accounts = $this->accounts->summaries($ids);
        $cards = $this->profiles->cards($ids);

        $query = is_string($arguments['query'] ?? null) ? mb_strtolower(trim($arguments['query'])) : '';
        $rows = [];
        foreach ($memberships as $m) {
            $account = $accounts[$m->user_id] ?? null;
            if ($account === null) {
                continue;
            }
            if ($query !== '' && ! str_contains(mb_strtolower($account->name), $query) && ! str_contains(mb_strtolower($account->accountName), $query) && ! str_contains(mb_strtolower($account->email), $query)) {
                continue;
            }
            $rows[] = [
                'memberId' => $m->id,
                'name' => $account->name,
                'email' => $account->email,
                'role' => $m->role->value,
                'status' => $m->status->value,
                'accountDisabled' => $account->disabled,
                'headline' => ($cards[$m->user_id] ?? null)?->headline,
            ];
        }

        $limit = is_int($arguments['limit'] ?? null) ? $arguments['limit'] : 20;
        $offset = is_string($arguments['cursor'] ?? null) ? (int) $arguments['cursor'] : 0;
        $page = array_slice($rows, $offset, $limit);
        $next = $offset + $limit < count($rows) ? (string) ($offset + $limit) : null;

        return ['members' => $page, 'total' => count($rows), 'nextCursor' => $next];
    }
}
