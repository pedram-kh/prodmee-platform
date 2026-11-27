<?php

namespace App\Domain\Slate\Models;

use App\Support\Tenancy\BelongsToCompany;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * A document on a project (P2-03, D2, D13): a company file in one of the five collections, with a
 * label and an order. The owner company's row; `added_as_company_id` names the partner that added it
 * (D7, P16), never a scope. The file itself is read through Platform's `Files` service (ArchTest:
 * a domain uses another only through its services).
 *
 * @property string $id
 * @property string $company_id
 * @property string $project_id
 * @property string $file_id
 * @property string $collection
 * @property string|null $label
 * @property int $position
 * @property string|null $added_by
 * @property string|null $added_as_company_id
 * @property string|null $deleted_by
 * @property Carbon|null $pinned_at
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property Carbon|null $deleted_at
 */
class ProjectDocument extends Model
{
    use BelongsToCompany, HasUuids, SoftDeletes;

    public const COLLECTIONS = ['pitch_deck', 'scripts', 'bible', 'budget', 'general', 'prepro_breakdown', 'prepro_schedule', 'prepro_permits', 'prepro_contracts', 'dailies', 'shooting_plans', 'post', 'delivery', 'greenlight'];

    protected $fillable = ['project_id', 'file_id', 'collection', 'label', 'position', 'added_by', 'added_as_company_id'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['pinned_at' => 'datetime'];
    }
}
