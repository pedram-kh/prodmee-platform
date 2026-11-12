<?php

namespace App\Domain\Tenancy\Models;

use App\Domain\Tenancy\Enums\CompanyRole;
use App\Support\Tenancy\BelongsToCompany;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * An invitation to a company (03-DATA-MODEL §3, P4 = A). Company-owned. The token is stored only as
 * a SHA-256 hash, and only once the mail job has generated it (plan T3).
 *
 * @property string $id
 * @property string $company_id
 * @property string $email
 * @property CompanyRole $role
 * @property string|null $invited_by
 * @property string|null $token_hash
 * @property Carbon $expires_at
 * @property Carbon|null $accepted_at
 * @property Carbon|null $revoked_at
 * @property Carbon|null $last_sent_at
 * @property int $send_count
 * @property Carbon $created_at
 */
class Invitation extends Model
{
    use BelongsToCompany, HasUuids;

    public const TTL_DAYS = 14;

    protected $fillable = ['company_id', 'email', 'role', 'invited_by', 'expires_at'];

    protected $attributes = ['send_count' => 0];

    protected function casts(): array
    {
        return [
            'role' => CompanyRole::class,
            'expires_at' => 'datetime',
            'accepted_at' => 'datetime',
            'revoked_at' => 'datetime',
            'last_sent_at' => 'datetime',
            'send_count' => 'integer',
        ];
    }

    /** @return BelongsTo<Company, $this> */
    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    /** Not accepted and not revoked (it may still be expired). */
    public function isLive(): bool
    {
        return $this->accepted_at === null && $this->revoked_at === null;
    }

    public function isExpired(): bool
    {
        return $this->expires_at->isPast();
    }

    public static function hashToken(string $token): string
    {
        return hash('sha256', $token);
    }
}
