<?php

namespace App\Domain\Platform\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use LogicException;

/**
 * An append-only activity row (P1-05, D2, P1 = A). The database refuses UPDATE, DELETE and TRUNCATE
 * (triggers); this base refuses them before any SQL is sent, so the mistake is caught in code too.
 * Rows are created only by App\Domain\Platform\Services\Activity (arch test).
 */
abstract class ActivityRecord extends Model
{
    use HasUuids;

    public const UPDATED_AT = null;

    protected function casts(): array
    {
        return ['properties' => 'array', 'created_at' => 'datetime'];
    }

    /** @param  Builder<static>  $query */
    protected function performUpdate(Builder $query): bool
    {
        throw new LogicException('Activity is append-only: '.static::class.' rows cannot be updated.');
    }

    public function delete(): bool
    {
        throw new LogicException('Activity is append-only: '.static::class.' rows cannot be deleted.');
    }

    public function forceDelete(): bool
    {
        throw new LogicException('Activity is append-only: '.static::class.' rows cannot be deleted.');
    }
}
