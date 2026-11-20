<?php

namespace App\Domain\Tenancy\Sicala\Tools;

use App\Domain\Sicala\Services\Tool;
use App\Domain\Sicala\Services\ToolContext;
use App\Domain\Sicala\Services\ToolFailed;
use App\Domain\Sicala\Services\ToolRisk;
use App\Domain\Tenancy\Actions\CreateInvitation;
use App\Domain\Tenancy\Enums\CompanyRole;
use App\Domain\Tenancy\Models\Invitation;
use App\Domain\Tenancy\Services\Companies;
use App\Support\Api\ApiError;
use Illuminate\Support\Facades\Gate;

/**
 * Invite someone to the current company (P1-06, C2, C6). A write: proposed, run only after the
 * person confirms, by the Team page's own policy (InvitationPolicy::create with the role) and
 * action (CreateInvitation: limits, mail, activity). Sícala can never invite an owner (C2): the
 * role is limited to admin, member and external in the schema, the rules and run(); owner
 * invitations stay on the Team page.
 */
final class InviteMember implements Tool
{
    public const ROLES = ['admin', 'member', 'external'];

    public function __construct(private readonly CreateInvitation $create, private readonly Companies $companies) {}

    public function name(): string
    {
        return 'invite_member';
    }

    public function description(): string
    {
        return 'Propose inviting a person to the current company by email, as admin, member or external (never owner: owners are invited on the Team page). '
            .'The person sees the exact email and role and must confirm before the invitation is sent.';
    }

    public function schema(): array
    {
        return ['type' => 'object', 'additionalProperties' => false, 'required' => ['email', 'name', 'role'], 'properties' => [
            'email' => ['type' => 'string', 'maxLength' => 254],
            'name' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 120],
            'role' => ['type' => 'string', 'enum' => self::ROLES],
        ]];
    }

    public function rules(): array
    {
        return [
            'email' => ['required', 'string', 'email:rfc', 'max:254'],
            'name' => ['required', 'string', 'min:1', 'max:120'],
            'role' => ['required', 'string', 'in:'.implode(',', self::ROLES)],
        ];
    }

    public function risk(): ToolRisk
    {
        return ToolRisk::Write;
    }

    public function doors(): array
    {
        return ['company'];
    }

    /** Offered to people who may invite at least one of the roles Sícala can propose. */
    public function allowed(ToolContext $context): bool
    {
        foreach (self::ROLES as $role) {
            if (Gate::forUser($context->user)->allows('create', [Invitation::class, CompanyRole::from($role)])) {
                return true;
            }
        }

        return false;
    }

    /** P2-06 (DC-2): nothing beyond allowed() and run()'s own checks for this tool. */
    public function authorize(array $arguments, ToolContext $context): ?string
    {
        return null;
    }

    /** The exact email and role, as the card shows them (C2). */
    public function summary(array $arguments, ToolContext $context): array
    {
        $company = $context->companyId === null ? '' : ($this->companies->names([$context->companyId])[$context->companyId] ?? '');

        return [
            'email' => is_string($arguments['email'] ?? null) ? $arguments['email'] : '',
            'name' => is_string($arguments['name'] ?? null) ? $arguments['name'] : '',
            'role' => is_string($arguments['role'] ?? null) ? $arguments['role'] : '',
            'company' => $company,
        ];
    }

    public function run(array $arguments, ToolContext $context): array
    {
        $role = CompanyRole::tryFrom(is_string($arguments['role'] ?? null) ? $arguments['role'] : '');
        // C2: never an owner, whatever reached this point.
        if ($role === null || $role === CompanyRole::Owner) {
            throw new ToolFailed('role_not_allowed');
        }
        if (! Gate::forUser($context->user)->allows('create', [Invitation::class, $role])) {
            throw new ToolFailed('forbidden');
        }
        $email = mb_strtolower(trim(is_string($arguments['email'] ?? null) ? $arguments['email'] : ''));
        $name = trim(is_string($arguments['name'] ?? null) ? $arguments['name'] : '');
        try {
            $invitation = ($this->create)($email, $name, $role, $context->userId);
        } catch (ApiError $e) {
            throw new ToolFailed($e->errorCode);
        }

        return ['invited' => true, 'invitationId' => $invitation->id, 'role' => $role->value, 'expiresAt' => $invitation->expires_at->toIso8601String()];
    }
}
