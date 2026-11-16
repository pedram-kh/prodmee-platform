<?php

namespace App\Domain\Platform\Services;

use App\Domain\Platform\Models\AccountActivity;
use App\Domain\Platform\Models\ActivityRecord;
use App\Domain\Platform\Models\CompanyActivity;
use App\Domain\Platform\Models\PlatformActivity;
use App\Support\Tenancy\CurrentCompany;
use Closure;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * The one activity recorder (P1-05, D2). Called from actions, inside the action's transaction
 * (P14 = A): a committed change has its row, a rolled-back one has none. Controllers never call
 * it. Properties are checked against the event's rules (ActivityEvent::properties).
 *
 * Scoped (PlatformServiceProvider): P2-02 half 2 walk G2 (P13 = B) keeps, for the length of one
 * partner write, the rows written in the owner's log inside setter S7, so PartnerWrite can record
 * the same events in the partner's own log once S7 has ended (no cross-tenant write).
 */
final class Activity
{
    /** @var list<array{event: ActivityEvent, actorId: string|null, properties: array<string, mixed>}>|null */
    private ?array $partnerEchoes = null;

    /**
     * Runs a partner write and returns its result with the company events it recorded inside S7.
     *
     * @template TReturn
     *
     * @param  Closure(): TReturn  $write
     * @return array{0: TReturn, 1: list<array{event: ActivityEvent, actorId: string|null, properties: array<string, mixed>}>}
     */
    public function collectingPartnerEchoes(Closure $write): array
    {
        $previous = $this->partnerEchoes;
        $this->partnerEchoes = [];
        try {
            $result = $write();
            $echoes = $this->partnerEchoes ?? [];

            return [$result, $echoes];
        } finally {
            $this->partnerEchoes = $previous;
        }
    }

    /**
     * In the current company (BelongsToCompany fills company_id; none set throws).
     *
     * @param  array<string, mixed>  $properties
     */
    public function company(ActivityEvent $event, ?string $actorId, ?string $subjectType = null, ?string $subjectId = null, array $properties = []): void
    {
        // P2-02 half 2 (P13): a partner's write, inside setter S7, names the partner company. Review
        // R6: `as_company_id` exists only there, and only as the grant's partner company; a caller
        // that passes it anywhere else, or another value, is refused.
        $grant = app(CurrentCompany::class)->partnerGrant();
        if (array_key_exists('as_company_id', $properties)
            && ($grant === null || $properties['as_company_id'] !== $grant->partnerCompanyId)) {
            throw new InvalidArgumentException("{$event->value}.as_company_id is set only inside setter S7, as the grant's partner company.");
        }
        if ($grant !== null) {
            if ($this->partnerEchoes !== null) {
                $this->partnerEchoes[] = ['event' => $event, 'actorId' => $actorId, 'properties' => $properties];
            }
            $properties['as_company_id'] = $grant->partnerCompanyId;
        }
        $this->write(new CompanyActivity, 'company', $event, $actorId, $properties, ['subject_type' => $subjectType, 'subject_id' => $subjectId], $grant !== null);
    }

    /** @param  array<string, mixed>  $properties */
    public function account(ActivityEvent $event, string $userId, ?string $actorId, array $properties = []): void
    {
        $this->write(new AccountActivity, 'account', $event, $actorId, $properties, ['user_id' => $userId]);
    }

    /** @param  array<string, mixed>  $properties */
    public function platform(ActivityEvent $event, ?string $actorId, ?string $subjectType = null, ?string $subjectId = null, array $properties = []): void
    {
        $this->write(new PlatformActivity, 'platform', $event, $actorId, $properties, ['subject_type' => $subjectType, 'subject_id' => $subjectId]);
    }

    /**
     * @param  array<string, mixed>  $properties
     * @param  array<string, string|null>  $columns
     */
    private function write(ActivityRecord $row, string $table, ActivityEvent $event, ?string $actorId, array $properties, array $columns, bool $asPartner = false): void
    {
        if (! in_array($table, $event->tables(), true)) {
            throw new InvalidArgumentException("Event {$event->value} is not recorded in {$table}_activity.");
        }
        $row->forceFill($columns + [
            'actor_id' => $actorId,
            'event' => $event->value,
            'properties' => self::checked($event, $properties, $asPartner),
        ]);
        $row->save();
    }

    /**
     * @param  array<string, mixed>  $properties
     * @return array<string, mixed>
     */
    public static function checked(ActivityEvent $event, array $properties, bool $asPartner = false): array
    {
        // P13: a company event written inside setter S7 carries the partner company (R6: only there).
        $rules = $event->properties() + ($asPartner ? ['as_company_id' => 'uuid'] : []);
        foreach ($properties as $key => $value) {
            $rule = $rules[$key] ?? throw new InvalidArgumentException("{$event->value} has no property '{$key}'.");
            [$kind, $allowed] = array_pad(explode(':', $rule, 2), 2, '');
            $values = explode(',', $allowed);
            $ok = match ($kind) {
                'enum' => is_string($value) && in_array($value, $values, true),
                'list' => is_array($value) && array_is_list($value) && self::allIn($value, $values),
                'int' => is_int($value),
                'bool' => is_bool($value),
                // An id (P1-07: the sign-in token, so history can show its device while it exists).
                'uuid' => is_string($value) && Str::isUuid($value),
                default => false,
            };
            if (! $ok) {
                throw new InvalidArgumentException("{$event->value}.{$key} must be {$rule}.");
            }
        }

        return $properties;
    }

    /**
     * @param  list<mixed>  $items
     * @param  list<string>  $allowed
     */
    private static function allIn(array $items, array $allowed): bool
    {
        foreach ($items as $item) {
            if (! is_string($item) || ! in_array($item, $allowed, true)) {
                return false;
            }
        }

        return true;
    }
}
