<?php

namespace App\Domain\Greenlight\Models;

use App\Support\Tenancy\BelongsToCompany;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A project's greenlight pipeline (P3): one per project; its stage, outcome and current round. Only the actions in App\Domain\Greenlight\Actions move it, each with one conditional update (GreenlightArchTest).
 *
 * @property string $id
 * @property string $company_id
 * @property string $project_id
 * @property string $stage
 * @property string $status
 * @property int $round
 * @property int $dev_loops
 * @property string|null $manager_id
 * @property string|null $created_by
 * @property Carbon|null $submitted_at
 * @property Carbon|null $sent_at
 * @property Carbon|null $decided_at
 * @property string|null $dropped_at_stage
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
class Greenlight extends Model
{
    use BelongsToCompany, HasUuids;

    protected $fillable = ['project_id', 'manager_id', 'created_by'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['round' => 'integer', 'dev_loops' => 'integer', 'submitted_at' => 'datetime', 'sent_at' => 'datetime', 'decided_at' => 'datetime'];
    }
}
