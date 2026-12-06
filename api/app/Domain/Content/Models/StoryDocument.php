<?php

namespace App\Domain\Content\Models;

use App\Domain\Content\Enums\DocumentKind;
use App\Domain\Content\Enums\MaterialVisibility;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A story's material (P4, 03-DATA-MODEL §9): one of the writer's own files (`user_files`,
 * collection `story_document`), its label, kind, visibility and place in the list.
 *
 * @property string $id
 * @property string $story_id
 * @property string $file_id
 * @property DocumentKind $kind
 * @property string $name
 * @property MaterialVisibility $visibility
 * @property int $position
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class StoryDocument extends Model
{
    use HasUuids;

    protected $fillable = ['story_id', 'file_id', 'kind', 'name', 'visibility', 'position'];

    protected $attributes = ['visibility' => 'gated', 'position' => 0];

    protected function casts(): array
    {
        return ['kind' => DocumentKind::class, 'visibility' => MaterialVisibility::class, 'position' => 'integer'];
    }

    /** @return BelongsTo<Story, $this> */
    public function story(): BelongsTo
    {
        return $this->belongsTo(Story::class);
    }
}
