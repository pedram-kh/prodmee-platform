<?php

namespace App\Domain\Slate\Models;

use App\Support\Tenancy\BelongsToCompany;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * A showcase (P2-04, DA-T14): several of the company's projects behind one link. Soft-deleted; its
 * token stops answering at once.
 *
 * @property string $id
 * @property string $company_id
 * @property string $token_hash
 * @property string $token_encrypted
 * @property string $title
 * @property string|null $note
 * @property bool $share_documents
 * @property Carbon|null $expires_at
 * @property int $view_count
 * @property Carbon|null $last_viewed_at
 * @property string|null $created_by
 * @property string|null $deleted_by
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property Carbon|null $deleted_at
 */
class Showcase extends Model
{
    use BelongsToCompany, HasUuids, SoftDeletes;

    protected $fillable = ['token_hash', 'token_encrypted', 'title', 'note', 'share_documents', 'expires_at', 'created_by'];

    protected $hidden = ['token_hash', 'token_encrypted'];

    protected function casts(): array
    {
        return ['share_documents' => 'boolean', 'expires_at' => 'datetime', 'last_viewed_at' => 'datetime', 'view_count' => 'integer'];
    }
}
