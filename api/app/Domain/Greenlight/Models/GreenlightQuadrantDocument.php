<?php

namespace App\Domain\Greenlight\Models;

use App\Support\Tenancy\BelongsToCompany;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * A project document of the `greenlight` collection attached to a quadrant (P3, P6 = A).
 *
 * @property string $id
 * @property string $company_id
 * @property string $greenlight_id
 * @property string $quadrant
 * @property string $project_document_id
 * @property string|null $added_by
 */
class GreenlightQuadrantDocument extends Model
{
    use BelongsToCompany, HasUuids;

    protected $fillable = ['greenlight_id', 'quadrant', 'project_document_id', 'added_by'];
}
