<?php

namespace App\Domain\Greenlight\Models;

use App\Support\Tenancy\BelongsToCompany;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A pipeline's intake form (P3, I4): the answers by key (config prodmee.greenlight.intake) and the documents provided (codes).
 *
 * @property string $id
 * @property string $company_id
 * @property string $greenlight_id
 * @property array<string, string> $fields
 * @property list<string> $documents_provided
 * @property Carbon|null $completed_at
 * @property string|null $updated_by
 */
class GreenlightIntake extends Model
{
    use BelongsToCompany, HasUuids;

    protected $table = 'greenlight_intake';

    protected $fillable = ['greenlight_id', 'fields', 'documents_provided', 'completed_at', 'updated_by'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['documents_provided' => 'array', 'completed_at' => 'datetime'];
    }

    /**
     * The answers by key, stored as a JSON object even when empty (the table's check: an empty PHP
     * array would otherwise be written as a JSON list).
     *
     * @return Attribute<array<string, string>, array<string, string>>
     */
    protected function fields(): Attribute
    {
        return Attribute::make(
            get: function (mixed $value): array {
                $decoded = is_string($value) ? json_decode($value, true) : null;

                return is_array($decoded) ? array_filter($decoded, 'is_string') : [];
            },
            set: fn (array $value): string => (string) json_encode((object) $value, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
        );
    }
}
