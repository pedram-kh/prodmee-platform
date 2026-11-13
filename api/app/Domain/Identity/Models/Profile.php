<?php

namespace App\Domain\Identity\Models;

use App\Domain\Identity\Enums\ProfileVisibility;
use App\Support\Database\TextArray;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * A person's shared profile (03-DATA-MODEL §2, P1-04 D2). Scope U: guarded by ProfilePolicy, not
 * by the company scope. Roles, locations and credits keep their order in `position`.
 *
 * @property string $id
 * @property string $user_id
 * @property string $display_name
 * @property string|null $headline
 * @property string|null $photo_file_id
 * @property string|null $bio
 * @property string|null $availability_note
 * @property list<string> $languages
 * @property list<string> $skills
 * @property array<string, string> $links
 * @property ProfileVisibility $visibility
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class Profile extends Model
{
    use HasUuids;

    protected $fillable = ['user_id', 'display_name', 'headline', 'bio', 'availability_note', 'languages', 'skills', 'links', 'visibility'];

    protected $attributes = ['visibility' => 'private', 'languages' => '{}', 'skills' => '{}', 'links' => '{}'];

    protected function casts(): array
    {
        return [
            'languages' => TextArray::class,
            'skills' => TextArray::class,
            'links' => 'array',
            'visibility' => ProfileVisibility::class,
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return HasMany<ProfileRole, $this> */
    public function roles(): HasMany
    {
        return $this->hasMany(ProfileRole::class)->orderBy('position');
    }

    /** @return HasMany<ProfileLocation, $this> */
    public function locations(): HasMany
    {
        return $this->hasMany(ProfileLocation::class)->orderBy('position');
    }

    /** @return HasMany<ProfileCredit, $this> */
    public function credits(): HasMany
    {
        return $this->hasMany(ProfileCredit::class)->orderBy('position');
    }
}
