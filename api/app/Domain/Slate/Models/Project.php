<?php

namespace App\Domain\Slate\Models;

use App\Support\Tenancy\BelongsToCompany;
use App\Support\Tenancy\PartnerGrant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * A project on a company's slate (P2-01, D2, D3): scope C, archived by soft delete and restored.
 * `stage` is written only by MoveProjectStage after creation (D4; SlateArchTest). Format and genre
 * are a built-in code or a company option (C7).
 *
 * @property string $id
 * @property string $company_id
 * @property string $title
 * @property string|null $format
 * @property string|null $format_option_id
 * @property string|null $genre
 * @property string|null $genre_option_id
 * @property string $stage
 * @property Carbon $stage_changed_at
 * @property string $origin
 * @property string $production_type CH-009 F11: proprietary, coproduction or service
 * @property string|null $budget_tier
 * @property string|null $language
 * @property string|null $episodes
 * @property string|null $territory
 * @property string|null $logline
 * @property string|null $tagline
 * @property string|null $concept
 * @property string|null $why_now
 * @property string|null $references_text
 * @property string|null $participants
 * @property string|null $packaging
 * @property string|null $notes
 * @property string|null $created_by
 * @property string|null $cover_file_id
 * @property string|null $story_id P4 run 2: the story a deal made it from
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property Carbon|null $deleted_at
 * @property-read CompanyProjectFormat|null $formatOption
 * @property-read CompanyProjectGenre|null $genreOption
 */
class Project extends Model
{
    use BelongsToCompany, HasUuids, SoftDeletes;

    /**
     * P2-02 half 2: set by PartnerAccess on a project another company shares with the current one
     * (never stored). Null for the current company's own projects.
     */
    public ?PartnerGrant $partnerGrant = null;

    /** The fields a person edits (UpdateProject); never stage, company or author. */
    public const EDITABLE = [
        'title', 'format', 'format_option_id', 'genre', 'genre_option_id', 'origin', 'budget_tier',
        'language', 'episodes', 'territory', 'logline', 'tagline', 'concept', 'why_now',
        'references_text', 'participants', 'packaging', 'notes', 'production_type',
    ];

    /** CH-009 F11: the production types, in their order on the forms and the filter. */
    public const PRODUCTION_TYPES = ['proprietary', 'coproduction', 'service'];

    protected $fillable = self::EDITABLE;

    protected $attributes = ['stage' => 'idea', 'origin' => 'internal', 'production_type' => 'proprietary'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['stage_changed_at' => 'datetime'];
    }

    /** @return BelongsTo<CompanyProjectFormat, $this> */
    public function formatOption(): BelongsTo
    {
        return $this->belongsTo(CompanyProjectFormat::class, 'format_option_id');
    }

    /** @return BelongsTo<CompanyProjectGenre, $this> */
    public function genreOption(): BelongsTo
    {
        return $this->belongsTo(CompanyProjectGenre::class, 'genre_option_id');
    }

    /** @return HasMany<ProjectChecklistItem, $this> */
    public function checklistItems(): HasMany
    {
        return $this->hasMany(ProjectChecklistItem::class);
    }

    /** @return HasMany<ProjectLink, $this> */
    public function links(): HasMany
    {
        return $this->hasMany(ProjectLink::class)->orderBy('position')->orderBy('id');
    }
}
