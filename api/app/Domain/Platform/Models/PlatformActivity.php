<?php

namespace App\Domain\Platform\Models;

use Illuminate\Support\Carbon;

/**
 * A platform-wide row (scope P), such as a global feature flag change (P4 = A).
 *
 * @property string $id
 * @property string|null $actor_id
 * @property string $event
 * @property string|null $subject_type
 * @property string|null $subject_id
 * @property array<string, mixed> $properties
 * @property Carbon $created_at
 */
class PlatformActivity extends ActivityRecord
{
    protected $table = 'platform_activity';
}
