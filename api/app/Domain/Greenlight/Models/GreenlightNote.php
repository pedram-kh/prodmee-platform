<?php

namespace App\Domain\Greenlight\Models;

use App\Support\Tenancy\BelongsToCompany;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * A note on a pipeline (P3): its author edits it; the author or a manager removes it (soft).
 *
 * @property string $id
 * @property string $company_id
 * @property string $greenlight_id
 * @property string|null $author_id
 * @property string $body
 * @property Carbon|null $edited_at
 * @property string|null $deleted_by
 * @property Carbon $created_at
 * @property Carbon|null $deleted_at
 */
class GreenlightNote extends Model
{
    use BelongsToCompany, HasUuids, SoftDeletes;

    protected $fillable = ['greenlight_id', 'author_id', 'body', 'edited_at', 'deleted_by'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['edited_at' => 'datetime'];
    }
}
