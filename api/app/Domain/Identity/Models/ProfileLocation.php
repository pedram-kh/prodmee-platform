<?php

namespace App\Domain\Identity\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * Where a person is based (up to 3).
 *
 * @property string $id
 * @property string $profile_id
 * @property string $country
 * @property string|null $city
 * @property int $position
 */
class ProfileLocation extends Model
{
    use HasUuids;

    protected $fillable = ['profile_id', 'country', 'city', 'position'];
}
