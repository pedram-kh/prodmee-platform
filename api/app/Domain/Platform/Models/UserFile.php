<?php

namespace App\Domain\Platform\Models;

use App\Domain\Platform\Enums\FileStatus;
use App\Domain\Platform\Enums\RejectionReason;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A file owned by a person (scope U), for example a profile photo. Guarded by policies, not by the
 * company scope: it has no company (P1-04, P1 = A).
 *
 * @property string $id
 * @property string $user_id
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
 * @property string|null $original_name P4: a document's own name (story materials)
 * @property string|null $checksum P4: the SHA-256 of a document's bytes (story materials)
 * @property Carbon|null $processed_at
 * @property Carbon|null $purged_at
 * @property Carbon|null $deleted_at
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
class UserFile extends Model
{
    use StoredFile;

    protected $fillable = ['user_id'];

    protected $attributes = ['status' => 'pending', 'meta' => '{}'];
}
