<?php

namespace App\Domain\Identity\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A platform admin's second factor (P1-07, D5). Scope U. The secret is encrypted at rest and never
 * returned after enrolment (C1). Counters and the last step change only through the single SQL
 * statements in Services\SecondFactors.
 *
 * @property string $id
 * @property string $user_id
 * @property string|null $secret_encrypted
 * @property Carbon|null $confirmed_at
 * @property Carbon|null $enrolment_open_until
 * @property int|null $last_step
 * @property int $failed_attempts
 * @property Carbon|null $locked_until
 */
final class SecondFactor extends Model
{
    use HasUuids;

    protected $table = 'user_second_factors';

    protected $fillable = ['user_id', 'secret_encrypted', 'confirmed_at', 'enrolment_open_until'];

    protected $hidden = ['secret_encrypted'];

    protected function casts(): array
    {
        return [
            'secret_encrypted' => 'encrypted',
            'confirmed_at' => 'datetime',
            'enrolment_open_until' => 'datetime',
            'locked_until' => 'datetime',
            'last_step' => 'integer',
            'failed_attempts' => 'integer',
        ];
    }
}
