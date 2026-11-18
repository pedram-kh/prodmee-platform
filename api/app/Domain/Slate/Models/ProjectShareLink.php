<?php

namespace App\Domain\Slate\Models;

use App\Support\Tenancy\BelongsToCompany;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A project's share link (P2-04, DA-T1, DA-T3): the token only as its SHA-256 and an encrypted copy.
 * Revoked or replaced, never deleted.
 *
 * @property string $id
 * @property string $company_id
 * @property string $project_id
 * @property string $token_hash
 * @property string $token_encrypted
 * @property bool $share_documents
 * @property Carbon|null $expires_at
 * @property int $view_count
 * @property Carbon|null $last_viewed_at
 * @property string|null $created_by
 * @property Carbon|null $revoked_at
 * @property string|null $revoked_by
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
class ProjectShareLink extends Model
{
    use BelongsToCompany, HasUuids;

    protected $fillable = ['project_id', 'token_hash', 'token_encrypted', 'share_documents', 'expires_at', 'created_by'];

    protected $hidden = ['token_hash', 'token_encrypted'];

    protected function casts(): array
    {
        return ['share_documents' => 'boolean', 'expires_at' => 'datetime', 'last_viewed_at' => 'datetime', 'revoked_at' => 'datetime', 'view_count' => 'integer'];
    }
}
