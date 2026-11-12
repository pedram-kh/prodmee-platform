<?php

namespace App\Domain\Identity\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Support\Str;
use Laravel\Sanctum\PersonalAccessToken as SanctumPersonalAccessToken;

/**
 * Sanctum token with a UUIDv7 key (P1-01, P5 = A).
 *
 * Sanctum looks a token up by the part before "|". With a uuid column on Postgres, a malformed
 * id would raise a database error (a 500) instead of failing authentication, so the id is
 * checked before any query (inventory I2).
 */
class PersonalAccessToken extends SanctumPersonalAccessToken
{
    use HasUuids;

    protected $table = 'personal_access_tokens';

    /**
     * @param  string  $token
     * @return static|null
     */
    public static function findToken($token)
    {
        if (! str_contains($token, '|')) {
            return null;
        }

        [$id] = explode('|', $token, 2);

        if (! Str::isUuid($id)) {
            return null;
        }

        return parent::findToken($token);
    }
}
