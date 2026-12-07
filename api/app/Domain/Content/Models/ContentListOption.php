<?php

namespace App\Domain\Content\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A format or genre writers choose from (P4 run 3, V4): scope P, written only by a platform admin
 * (ManageContentLists). A built-in's null name is its translated label.
 *
 * @property string $id
 * @property string $kind
 * @property string $code
 * @property bool $builtin
 * @property string|null $name_en
 * @property string|null $name_es
 * @property int $position
 * @property Carbon|null $hidden_at
 * @property string|null $created_by
 * @property string|null $updated_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class ContentListOption extends Model
{
    use HasUuids;

    protected $fillable = ['kind', 'code', 'builtin', 'name_en', 'name_es', 'position', 'hidden_at', 'created_by', 'updated_by'];

    protected function casts(): array
    {
        return ['builtin' => 'boolean', 'position' => 'integer', 'hidden_at' => 'datetime'];
    }
}
