<?php

namespace App\Domain\Slate\Models;

use App\Support\Tenancy\BelongsToCompany;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * An internal comment on a project (P2-01, D7, P8 = A): the author's name is read when shown;
 * `author_name` only for imported comments whose author is gone.
 *
 * @property string $id
 * @property string $company_id
 * @property string $project_id
 * @property string|null $author_id
 * @property string|null $author_name
 * @property string $body
 * @property string|null $deleted_by
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property Carbon|null $deleted_at
 */
class ProjectComment extends Model
{
    use BelongsToCompany, HasUuids, SoftDeletes;

    protected $fillable = ['project_id', 'author_id', 'body'];
}
