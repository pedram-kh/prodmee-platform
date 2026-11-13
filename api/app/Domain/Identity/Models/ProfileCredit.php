<?php

namespace App\Domain\Identity\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * A credit. Typed by hand in P1-04: source 'manual', verified false; neither is fillable from a
 * request (D2).
 *
 * @property string $id
 * @property string $profile_id
 * @property string $title
 * @property string $role
 * @property int|null $year
 * @property string $source
 * @property bool $verified
 * @property int $position
 */
class ProfileCredit extends Model
{
    use HasUuids;

    protected $fillable = ['profile_id', 'title', 'role', 'year', 'position'];

    protected $attributes = ['source' => 'manual', 'verified' => false];

    protected function casts(): array
    {
        return ['year' => 'integer', 'verified' => 'boolean', 'position' => 'integer'];
    }
}
