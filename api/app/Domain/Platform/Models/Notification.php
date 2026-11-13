<?php

namespace App\Domain\Platform\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * An in-app notification (scope U: the recipient's). `about_company_id` names the company it
 * concerns without owning the row (tenancy contract 8).
 *
 * @property string $id
 * @property string $user_id
 * @property string|null $about_company_id
 * @property string|null $actor_id
 * @property string $type
 * @property array<string, mixed> $data
 * @property Carbon|null $read_at
 * @property Carbon|null $emailed_at
 * @property Carbon $created_at
 */
class Notification extends Model
{
    use HasUuids;

    public const UPDATED_AT = null;

    protected $fillable = ['user_id', 'about_company_id', 'actor_id', 'type', 'data'];

    protected function casts(): array
    {
        return ['data' => 'array', 'read_at' => 'datetime', 'emailed_at' => 'datetime', 'created_at' => 'datetime'];
    }
}
