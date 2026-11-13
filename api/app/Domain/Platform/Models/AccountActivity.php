<?php

namespace App\Domain\Platform\Models;

use Illuminate\Support\Carbon;

/**
 * A person's own security row (scope U): sign-ins, sign-outs, account and profile events.
 *
 * @property string $id
 * @property string $user_id
 * @property string|null $actor_id
 * @property string $event
 * @property array<string, mixed> $properties
 * @property Carbon $created_at
 */
class AccountActivity extends ActivityRecord
{
    protected $table = 'account_activity';
}
