<?php

namespace App\Domain\Slate\Actions;

use App\Domain\Platform\Services\Activity;
use App\Domain\Platform\Services\ActivityEvent;
use App\Domain\Slate\Exceptions\BuyerExists;
use App\Domain\Slate\Exceptions\BuyerHasPitches;
use App\Domain\Slate\Exceptions\ProjectArchived;
use App\Domain\Slate\Models\Buyer;
use App\Domain\Slate\Models\Pitch;
use App\Domain\Slate\Models\Project;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * Buyers and pitches (P2-04, QA11, QA12, DA-T11, DA-T12, DA-T13). Every change is recorded in the
 * company's activity (ids only; names are read when the log is shown). Removal is soft (STANDARDS
 * §2.5); a buyer with live pitches is not deleted. A pitch on an archived project is not changed.
 */
final class ManageSales
{
    public function __construct(private readonly Activity $activity) {}

    /** @param  array{platform: string, contact?: string|null, contactRole?: string|null, territory?: string|null, notes?: string|null}  $fields */
    public function createBuyer(array $fields, string $actorId): Buyer
    {
        return $this->unique(fn () => DB::transaction(function () use ($fields, $actorId): Buyer {
            $buyer = Buyer::query()->create(self::buyerColumns($fields) + ['created_by' => $actorId]);
            $this->activity->company(ActivityEvent::BuyerCreated, $actorId, 'buyer', $buyer->id);

            return $buyer;
        }));
    }

    /** @param  array<string, string|null>  $fields */
    public function updateBuyer(Buyer $buyer, array $fields, string $actorId): Buyer
    {
        return $this->unique(fn () => DB::transaction(function () use ($buyer, $fields, $actorId): Buyer {
            $buyer->fill(self::buyerColumns($fields))->save();
            $this->activity->company(ActivityEvent::BuyerUpdated, $actorId, 'buyer', $buyer->id);

            return $buyer;
        }));
    }

    public function deleteBuyer(Buyer $buyer, string $actorId): void
    {
        DB::transaction(function () use ($buyer, $actorId): void {
            $locked = Buyer::query()->whereKey($buyer->id)->lockForUpdate()->firstOrFail();
            if (Pitch::query()->where('buyer_id', $locked->id)->exists()) {
                throw new BuyerHasPitches;
            }
            $locked->deleted_by = $actorId;
            $locked->save();
            $locked->delete();
            $this->activity->company(ActivityEvent::BuyerDeleted, $actorId, 'buyer', $locked->id);
        });
    }

    /** @param  array{status?: string, lastContactOn?: string|null, nextStep?: string|null}  $fields */
    public function createPitch(Project $project, Buyer $buyer, array $fields, string $actorId): Pitch
    {
        self::live($project);

        return DB::transaction(function () use ($project, $buyer, $fields, $actorId): Pitch {
            $pitch = Pitch::query()->create(self::pitchColumns($fields) + [
                'status' => 'preparing',
                'project_id' => $project->id,
                'buyer_id' => $buyer->id,
                'status_changed_at' => now(),
                'created_by' => $actorId,
            ]);
            $this->activity->company(ActivityEvent::PitchCreated, $actorId, 'pitch', $pitch->id);

            return $pitch;
        });
    }

    /** @param  array{status?: string, lastContactOn?: string|null, nextStep?: string|null, buyerId?: string}  $fields */
    public function updatePitch(Pitch $pitch, Project $project, ?Buyer $buyer, array $fields, string $actorId): Pitch
    {
        self::live($project);

        return DB::transaction(function () use ($pitch, $buyer, $fields, $actorId): Pitch {
            $from = $pitch->status;
            $pitch->fill(self::pitchColumns($fields));
            if ($buyer !== null) {
                $pitch->buyer_id = $buyer->id;
            }
            $statusChanged = $pitch->status !== $from;
            if ($statusChanged) {
                $pitch->status_changed_at = now();
            }
            $changedOther = array_diff(array_keys($pitch->getDirty()), ['status', 'status_changed_at', 'updated_at']) !== [];
            $pitch->save();
            if ($statusChanged) {
                $this->activity->company(ActivityEvent::PitchStatusChanged, $actorId, 'pitch', $pitch->id, ['from' => $from, 'to' => $pitch->status]);
            }
            if ($changedOther) {
                $this->activity->company(ActivityEvent::PitchUpdated, $actorId, 'pitch', $pitch->id);
            }

            return $pitch;
        });
    }

    public function deletePitch(Pitch $pitch, Project $project, string $actorId): void
    {
        self::live($project);
        DB::transaction(function () use ($pitch, $actorId): void {
            $pitch->deleted_by = $actorId;
            $pitch->save();
            $pitch->delete();
            $this->activity->company(ActivityEvent::PitchDeleted, $actorId, 'pitch', $pitch->id);
        });
    }

    private static function live(Project $project): void
    {
        if ($project->trashed()) {
            throw new ProjectArchived;
        }
    }

    /**
     * @template T
     *
     * @param  callable(): T  $write
     * @return T
     */
    private function unique(callable $write): mixed
    {
        try {
            return $write();
        } catch (UniqueConstraintViolationException) {
            throw new BuyerExists;
        }
    }

    /**
     * @param  array<string, string|null>  $fields
     * @return array<string, string|null>
     */
    private static function buyerColumns(array $fields): array
    {
        $map = ['platform' => 'platform', 'contact' => 'contact', 'contactRole' => 'contact_role', 'territory' => 'territory', 'notes' => 'notes'];
        $out = [];
        foreach ($map as $api => $column) {
            if (array_key_exists($api, $fields)) {
                $value = $fields[$api];
                $out[$column] = is_string($value) && trim($value) !== '' ? trim($value) : null;
            }
        }

        return $out;
    }

    /**
     * @param  array<string, string|null>  $fields
     * @return array<string, string|null>
     */
    private static function pitchColumns(array $fields): array
    {
        $out = [];
        if (isset($fields['status'])) {
            $out['status'] = $fields['status'];
        }
        if (array_key_exists('lastContactOn', $fields)) {
            $out['last_contact_on'] = $fields['lastContactOn'] ?: null;
        }
        if (array_key_exists('nextStep', $fields)) {
            $value = $fields['nextStep'];
            $out['next_step'] = is_string($value) && trim($value) !== '' ? trim($value) : null;
        }

        return $out;
    }
}
