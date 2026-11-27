<?php

namespace App\Domain\Greenlight\Models;

use App\Support\Tenancy\BelongsToCompany;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * A person named to decide Initial review or Gut-check (P3).
 *
 * @property string $id
 * @property string $company_id
 * @property string $greenlight_id
 * @property string $stage
 * @property string $user_id
 * @property string|null $added_by
 */
class GreenlightApprover extends Model
{
    use BelongsToCompany, HasUuids;

    protected $fillable = ['greenlight_id', 'stage', 'user_id', 'added_by'];
}
