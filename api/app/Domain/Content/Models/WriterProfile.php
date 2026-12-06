<?php

namespace App\Domain\Content\Models;

use App\Domain\Content\Enums\WriterStatus;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * The writer persona (P4, 03-DATA-MODEL §9). Scope U: one per user; read and written only for the
 * signed-in person (`EnsureWriter`), or as a story's public author.
 *
 * @property string $id
 * @property string $user_id
 * @property string $pen_name
 * @property string|null $representation
 * @property WriterStatus $status
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class WriterProfile extends Model
{
    use HasUuids;

    protected $fillable = ['user_id', 'pen_name', 'representation', 'status'];

    protected $attributes = ['status' => 'active'];

    protected function casts(): array
    {
        return ['status' => WriterStatus::class];
    }

    /** @return HasMany<Story, $this> */
    public function stories(): HasMany
    {
        return $this->hasMany(Story::class, 'writer_id');
    }
}
