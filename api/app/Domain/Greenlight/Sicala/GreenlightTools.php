<?php

namespace App\Domain\Greenlight\Sicala;

use App\Domain\Greenlight\Services\GreenlightAccess;
use App\Domain\Greenlight\Services\Pipeline;
use App\Domain\Greenlight\Services\Pools;
use App\Domain\Identity\Services\Accounts;
use App\Domain\Sicala\Services\ToolContext;
use App\Domain\Sicala\Services\ToolFailed;
use App\Support\Api\ApiError;
use Closure;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * What Sícala's greenlight tools share (P3 Part B): the pipeline through GreenlightAccess (the routes'
 * one rule), the refusal codes the routes answer, labels in the person's language, and each action's
 * refusal mapped to a code. Every write tool calls the same action as its route, as the person.
 */
final class GreenlightTools
{
    public function __construct(
        private readonly GreenlightAccess $access,
        private readonly Pools $pools,
        private readonly Accounts $accounts,
    ) {}

    public function pipeline(mixed $projectId): ?Pipeline
    {
        return is_string($projectId) ? $this->access->find($projectId) : null;
    }

    /**
     * The route's refusal for this call, or null: `not_found` (cannot view, or not started),
     * `project_archived`, `forbidden` (`run`: not an insider; `decide`: not a manager).
     */
    public function refusal(mixed $projectId, string $need): ?string
    {
        $p = $this->pipeline($projectId);
        if ($p === null || ($need !== 'start' && $p->greenlight === null)) {
            return 'not_found';
        }
        if ($p->project->archived) {
            return 'project_archived';
        }

        return match ($need) {
            'start' => $p->greenlight !== null ? 'greenlight_exists' : (GreenlightAccess::canStart($p) ? null : 'forbidden'),
            'run' => GreenlightAccess::canRun($p) ? null : 'forbidden',
            'score' => GreenlightAccess::canScore($p) ? null : 'forbidden',
            'decide' => GreenlightAccess::canDecide($p) ? null : 'forbidden',
            default => null,
        };
    }

    /** A vote at this stage and round: the person is in its pool and it is the open stage and round. */
    public function voteRefusal(mixed $projectId, mixed $stage, mixed $round, string $userId): ?string
    {
        $p = $this->pipeline($projectId);
        $gl = $p?->greenlight;
        if ($p === null || $gl === null) {
            return 'not_found';
        }
        if ($p->project->archived) {
            return 'project_archived';
        }
        $round = is_int($round) ? $round : (is_string($round) && ctype_digit($round) ? (int) $round : -1);
        if (! is_string($stage) || $gl->status !== 'open' || $gl->stage !== $stage || $gl->round !== $round) {
            return 'greenlight_vote_closed';
        }

        return in_array($userId, $this->pools->of($gl, $stage), true) ? null : 'forbidden';
    }

    /**
     * Run an action; its refusal becomes the route's error code (never a message).
     *
     * @template T
     *
     * @param  Closure(): T  $write
     * @return T
     */
    public function guard(Closure $write): mixed
    {
        try {
            return $write();
        } catch (ApiError $e) {
            throw new ToolFailed($e->errorCode);
        } catch (AuthorizationException) {
            throw new ToolFailed('forbidden');
        } catch (NotFoundHttpException) {
            throw new ToolFailed('not_found');
        } catch (ValidationException) {
            throw new ToolFailed('invalid');
        }
    }

    public function locale(ToolContext $context): string
    {
        return $this->accounts->findById($context->userId)->locale ?? 'en';
    }

    public function label(string $group, ?string $code, string $locale): string
    {
        if ($code === null) {
            return '';
        }
        $label = __("greenlight.$group.$code", [], $locale);

        return is_string($label) ? $label : $code;
    }

    public function personName(?string $userId): string
    {
        return $userId === null ? '' : ($this->accounts->findById($userId)->name ?? '');
    }

    /** @param  array<string, mixed>  $arguments */
    public static function str(array $arguments, string $key): string
    {
        return is_string($arguments[$key] ?? null) ? $arguments[$key] : '';
    }

    /** @param  array<string, mixed>  $arguments */
    public static function int(array $arguments, string $key): int
    {
        $value = $arguments[$key] ?? null;

        return is_int($value) ? $value : (is_string($value) && ctype_digit($value) ? (int) $value : 0);
    }

    public static function offered(ToolContext $context): bool
    {
        return $context->companyId !== null && in_array($context->role, ['owner', 'admin', 'member'], true);
    }
}
