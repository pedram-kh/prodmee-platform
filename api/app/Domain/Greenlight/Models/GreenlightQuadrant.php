<?php

namespace App\Domain\Greenlight\Models;

use App\Support\Tenancy\BelongsToCompany;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * One of the four quadrants of a pipeline (P3): its score (strong, ok, weak) and note.
 *
 * @property string $id
 * @property string $company_id
 * @property string $greenlight_id
 * @property string $quadrant
 * @property string|null $score
 * @property string|null $note
 * @property string|null $scored_by
 */
class GreenlightQuadrant extends Model
{
    use BelongsToCompany, HasUuids;

    protected $fillable = ['greenlight_id', 'quadrant', 'score', 'note', 'scored_by'];
}
