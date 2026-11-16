<?php

namespace App\Domain\Platform\Models;

use App\Domain\Platform\Enums\FileStatus;
use App\Domain\Platform\Enums\RejectionReason;
use App\Support\Tenancy\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A file owned by a company (scope C), for example its logo. Company-owned: BelongsToCompany, so
 * every query fails closed without a current company (P1-04, P1 = A; tenancy contract 1-2).
 *
 * @property string $id
 * @property string $company_id
 * @property string $collection
 * @property FileStatus $status
 * @property RejectionReason|null $rejection_reason
 * @property string $declared_type
 * @property int $declared_bytes
 * @property string $s3_key
 * @property string|null $mime_type
 * @property int|null $size_bytes
 * @property array<string, mixed> $meta
 * @property string|null $uploaded_by
 * @property string|null $original_name
 * @property string|null $checksum
 * @property Carbon|null $processed_at
 * @property Carbon|null $purged_at
 * @property Carbon|null $deleted_at
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
class CompanyFile extends Model
{
    use BelongsToCompany, StoredFile;

    protected $fillable = ['company_id'];

    protected $attributes = ['status' => 'pending', 'meta' => '{}'];
}
