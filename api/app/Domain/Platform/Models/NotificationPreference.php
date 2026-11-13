<?php

namespace App\Domain\Platform\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * A person's changed preference for one notification type (scope U).
 *
 * @property string $id
 * @property string $user_id
 * @property string $type
 * @property bool $in_app
 * @property bool $email
 */
class NotificationPreference extends Model
{
    use HasUuids;

    protected $fillable = ['user_id', 'type', 'in_app', 'email'];

    protected function casts(): array
    {
        return ['in_app' => 'boolean', 'email' => 'boolean'];
    }
}
