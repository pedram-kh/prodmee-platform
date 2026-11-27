<?php

namespace App\Domain\Greenlight\Models;

use App\Support\Tenancy\BelongsToCompany;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A pipeline's intake form (P3, I4): the answers by key (config prodmee.greenlight.intake) and the documents provided (codes).
 *
 * @property string $id
 * @property string $company_id
 * @property string $greenlight_id
 * @property array<string, string> $fields
 * @property list<string> $documents_provided
 * @property Carbon|null $completed_at
 * @property string|null $updated_by
 */
class GreenlightIntake extends Model
{
    use BelongsToCompany, HasUuids;

    protected $table = 'greenlight_intake';

    protected $fillable = ['greenlight_id', 'fields', 'documents_provided', 'completed_at', 'updated_by'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['fields' => 'array', 'documents_provided' => 'array', 'completed_at' => 'datetime'];
    }
}
