<?php

namespace App\Domain\Greenlight\Models;

use App\Support\Tenancy\BelongsToCompany;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * One answered item of the 22-document check-list (P3, I5): received, result and a note.
 *
 * @property string $id
 * @property string $company_id
 * @property string $greenlight_id
 * @property int $item_no
 * @property string|null $received
 * @property string|null $result
 * @property string|null $note
 * @property string|null $updated_by
 */
class GreenlightChecklistItem extends Model
{
    use BelongsToCompany, HasUuids;

    protected $table = 'greenlight_checklist';

    protected $fillable = ['greenlight_id', 'item_no', 'received', 'result', 'note', 'updated_by'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['item_no' => 'integer'];
    }
}
