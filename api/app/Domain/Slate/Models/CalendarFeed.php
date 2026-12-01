<?php

namespace App\Domain\Slate\Models;

use App\Support\Tenancy\BelongsToCompany;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A person's calendar subscribe link in one company (CH-010 T6). The token itself is never stored:
 * its hash (the lookup) and an encrypted copy (to show it again). See CalendarFeeds.
 *
 * @property string $id
 * @property string $company_id
 * @property string $user_id
 * @property string $token_hash
 * @property string $token_encrypted
 * @property bool $include_tasks
 * @property Carbon|null $last_used_at
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
class CalendarFeed extends Model
{
    use BelongsToCompany, HasUuids;

    /** T6b: never serialised, never in an error or a log line. */
    protected $hidden = ['token_hash', 'token_encrypted'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['include_tasks' => 'boolean', 'last_used_at' => 'datetime'];
    }
}
