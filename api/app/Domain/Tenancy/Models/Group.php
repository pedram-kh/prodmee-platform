<?php

namespace App\Domain\Tenancy\Models;

use App\Support\Tenancy\BelongsToCompany;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * A group of a company's people (CH-008, G1): owners and admins name it and put owners, admins and
 * members in it (G2). Removed = soft-deleted (P1 = A): its rows stay and give nothing (C1).
 *
 * @property string $id
 * @property string $company_id
 * @property string $name
 * @property string|null $created_by
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property Carbon|null $deleted_at
 */
class Group extends Model
{
    use BelongsToCompany, HasUuids, SoftDeletes;

    protected $fillable = ['name', 'created_by'];
}
