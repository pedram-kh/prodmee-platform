<?php

namespace App\Domain\Identity\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * One of a profile's roles (up to 5; position 0 is the main one).
 *
 * @property string $id
 * @property string $profile_id
 * @property string $label
 * @property int $position
 */
class ProfileRole extends Model
{
    use HasUuids;

    protected $fillable = ['profile_id', 'label', 'position'];
}
