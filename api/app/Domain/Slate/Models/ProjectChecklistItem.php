<?php

namespace App\Domain\Slate\Models;

use App\Support\Tenancy\BelongsToCompany;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * One ticked (or once-ticked) checklist item of a project (P2-01, D7): who ticked it and when.
 *
 * @property string $id
 * @property string $company_id
 * @property string $project_id
 * @property string $item_key
 * @property bool $done
 * @property string|null $done_by
 * @property Carbon|null $done_at
 */
class ProjectChecklistItem extends Model
{
    use BelongsToCompany, HasUuids;

    protected $fillable = ['project_id', 'item_key', 'done', 'done_by', 'done_at'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['done' => 'boolean', 'done_at' => 'datetime'];
    }
}
