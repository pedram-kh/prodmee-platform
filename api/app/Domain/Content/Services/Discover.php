<?php

namespace App\Domain\Content\Services;

use App\Domain\Content\Enums\StoryStatus;
use App\Domain\Content\Enums\WriterStatus;
use App\Domain\Content\Models\Story;
use App\Domain\Identity\Services\Accounts;
use Illuminate\Database\Eloquent\Builder;

/**
 * Discover (P4, P5 = A, Clearance Q4, Q5): published stories (available, negotiating, optioned) of a
 * writer whose persona is active and whose account is not disabled. Never a draft or a withdrawn
 * story. The search reads the generated `stories.search` column only: title, logline, tagline,
 * format, genre and language, accents folded (`content_fold`); never the concept, never a material's
 * name or text. Newest first.
 */
final class Discover
{
    public const PER_PAGE = 24;

    public function __construct(private readonly Accounts $accounts) {}

    /** @return Builder<Story> */
    public function published(): Builder
    {
        return Story::query()
            ->whereIn('stories.status', StoryStatus::published())
            ->whereHas('writer', fn (Builder $w) => $w->where('status', WriterStatus::Active->value)
                ->whereIn('user_id', $this->accounts->enabledIds()));
    }

    /**
     * @param  array{q?: string|null, format?: string|null, genre?: string|null, status?: string|null, stage?: string|null, language?: string|null}  $filters
     * @return Builder<Story>
     */
    public function search(array $filters): Builder
    {
        $query = $this->published()->with('writer');
        $terms = self::tsquery($filters['q'] ?? null);
        if ($terms !== null) {
            $query->whereRaw("stories.search @@ to_tsquery('simple', content_fold(?))", [$terms]);
        }
        foreach (['format' => 'format', 'genre' => 'genre', 'status' => 'status', 'stage' => 'production_stage', 'language' => 'language'] as $key => $column) {
            $value = $filters[$key] ?? null;
            if (is_string($value) && $value !== '') {
                $query->where('stories.'.$column, $value);
            }
        }

        return $query->orderByDesc('stories.published_at')->orderByDesc('stories.id');
    }

    /** A published story a producer may open, or null (404). */
    public function find(string $id): ?Story
    {
        return $this->published()->with('writer')->whereKey($id)->first();
    }

    /**
     * The words of a search as a prefix query ("word1:* & word2:*"): letters and digits only, at most
     * eight words of 40 characters, so no input reaches the query syntax.
     */
    public static function tsquery(?string $q): ?string
    {
        if ($q === null) {
            return null;
        }
        preg_match_all('/[\p{L}\p{N}]+/u', mb_strtolower($q, 'UTF-8'), $m);
        $words = array_slice(array_map(fn (string $w) => mb_substr($w, 0, 40, 'UTF-8'), $m[0]), 0, 8);

        return $words === [] ? null : implode(' & ', array_map(fn (string $w) => $w.':*', $words));
    }
}
