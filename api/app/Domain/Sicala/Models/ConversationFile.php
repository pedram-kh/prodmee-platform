<?php

namespace App\Domain\Sicala\Models;

use App\Support\Tenancy\BelongsToCompany;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A file dropped into a company Sícala conversation (P2-06 C-S5, D-C3): private to the
 * conversation's owner; filed into a project by place_file; removed after 30 days if never filed.
 *
 * @property string $id
 * @property string $company_id
 * @property string $conversation_id
 * @property string $file_id
 * @property string|null $added_by
 * @property Carbon|null $filed_at
 * @property Carbon $created_at
 */
class ConversationFile extends Model
{
    use BelongsToCompany, HasUuids;

    public const UPDATED_AT = null;

    protected $table = 'sicala_conversation_files';

    protected $fillable = ['conversation_id', 'file_id', 'added_by', 'filed_at'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['filed_at' => 'datetime'];
    }
}
