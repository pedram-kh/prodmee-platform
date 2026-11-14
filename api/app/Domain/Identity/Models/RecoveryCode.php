<?php

namespace App\Domain\Identity\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A recovery code for the second factor (P1-07, P7 = A): only its HMAC is stored, and it is spent
 * by one conditional UPDATE (C1).
 *
 * @property string $id
 * @property string $user_id
 * @property string $code_hmac
 * @property Carbon|null $used_at
 */
final class RecoveryCode extends Model
{
    use HasUuids;

    public const UPDATED_AT = null;

    protected $table = 'user_recovery_codes';

    protected $fillable = ['user_id', 'code_hmac'];

    protected function casts(): array
    {
        return ['used_at' => 'datetime'];
    }
}
