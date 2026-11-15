<?php

namespace App\Domain\Slate\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * What a company's own formats and genres share (P2-01, C7; addendum A2). Two tables, one per
 * kind, so a project's composite key reaches only an option of the right kind.
 *
 * @property string $id
 * @property string $company_id
 * @property string $name
 * @property Carbon|null $hidden_at
 * @property string|null $created_by
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
abstract class ProjectOption extends Model
{
    use HasUuids;

    protected $fillable = ['name', 'hidden_at', 'created_by'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['hidden_at' => 'datetime'];
    }

    /** `format` or `genre`. */
    abstract public static function kind(): string;

    /** The column of `projects` that refers to this kind. */
    public static function projectColumn(): string
    {
        return self::projectColumnFor(static::kind());
    }

    public static function projectColumnFor(string $kind): string
    {
        return $kind.'_option_id';
    }
}
