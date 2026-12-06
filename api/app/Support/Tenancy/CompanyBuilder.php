<?php

namespace App\Support\Tenancy;

use Illuminate\Contracts\Database\Query\Expression;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

/**
 * The query builder of every company-owned model (P1-02 review F1). Model hooks guard save() and
 * create(); this guards the bulk write paths that skip them:
 * - insert, insertOrIgnore, insertGetId, insertOrIgnoreReturning, upsert (and fillAndInsert*,
 *   which call them): each row's company_id is filled from the current company, a different one is
 *   refused, and there must be a current company;
 * - insertUsing, insertOrIgnoreUsing, updateOrInsert, updateFrom: refused (their rows cannot be
 *   checked here);
 * - update, increment, decrement, incrementEach, decrementEach, and upsert's update list: setting
 *   company_id is refused.
 * A model saved "quietly" still writes through this builder, so the checks hold without events.
 * Inside setter S8 (a public page's read, P2-04) every write path here throws (refuseInPublicRead).
 *
 * @template TModel of Model
 *
 * @extends Builder<TModel>
 */
class CompanyBuilder extends Builder
{
    /** @param  array<mixed>  $values */
    public function insert(array $values): bool
    {
        return $this->toBase()->insert($this->guardRows($values));
    }

    /** @param  array<mixed>  $values */
    public function insertOrIgnore(array $values): int
    {
        return $this->toBase()->insertOrIgnore($this->guardRows($values));
    }

    /**
     * @param  array<string, mixed>  $values
     * @param  string|null  $sequence
     */
    public function insertGetId(array $values, $sequence = null): int
    {
        /** @var array<string, mixed> $row */
        $row = $this->guardRows($values);

        return $this->toBase()->insertGetId($row, $sequence);
    }

    /**
     * @param  array<mixed>  $values
     * @param  non-empty-array<non-empty-string>  $returning
     * @param  non-empty-array<non-empty-string>|non-empty-string|null  $uniqueBy
     * @return Collection<int, \stdClass>
     */
    public function insertOrIgnoreReturning(array $values, array $returning = ['*'], array|string|null $uniqueBy = null)
    {
        return $this->toBase()->insertOrIgnoreReturning($this->guardRows($values), $returning, $uniqueBy);
    }

    /**
     * @param  array<mixed>  $values
     * @param  array<int, string>|string  $uniqueBy
     * @param  array<mixed>|null  $update
     */
    public function upsert(array $values, $uniqueBy, $update = null): int
    {
        if (is_array($update)) {
            foreach ($update as $key => $value) {
                if (self::isCompanyColumn(is_string($key) ? $key : (is_string($value) ? $value : ''))) {
                    throw new CompanyMismatch('An upsert may not update company_id.');
                }
            }
        }

        /** @var array<int|string, array<string, mixed>|bool|float|int|object|string|null> $rows */
        $rows = $this->guardRows($values);

        return parent::upsert($rows, $uniqueBy, $update);
    }

    /**
     * @param  array<int, string>  $columns
     * @param  mixed  $query
     */
    public function insertUsing(array $columns, $query): never
    {
        throw new CompanyMismatch('insertUsing is not allowed on a company-owned model: its rows cannot be checked.');
    }

    /**
     * @param  array<int, string>  $columns
     * @param  mixed  $query
     */
    public function insertOrIgnoreUsing(array $columns, $query): never
    {
        throw new CompanyMismatch('insertOrIgnoreUsing is not allowed on a company-owned model: its rows cannot be checked.');
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @param  array<string, mixed>|callable  $values
     */
    public function updateOrInsert(array $attributes, array|callable $values = []): never
    {
        throw new CompanyMismatch('updateOrInsert is not allowed on a company-owned model; use updateOrCreate.');
    }

    /** @param  array<string, mixed>  $values */
    public function updateFrom(array $values): never
    {
        throw new CompanyMismatch('updateFrom is not allowed on a company-owned model.');
    }

    /** @param  array<string, mixed>  $values */
    public function update(array $values): int
    {
        $this->refuseInPublicRead();
        self::refuseCompanyColumn($values);

        return parent::update($values);
    }

    /**
     * @param  string|Expression  $column
     * @param  float|int  $amount
     * @param  array<string, mixed>  $extra
     */
    public function increment($column, $amount = 1, array $extra = []): int
    {
        $this->refuseInPublicRead();
        self::refuseCompanyColumn([is_string($column) ? $column : '' => null] + $extra);

        return parent::increment($column, $amount, $extra);
    }

    /**
     * @param  string|Expression  $column
     * @param  float|int  $amount
     * @param  array<string, mixed>  $extra
     */
    public function decrement($column, $amount = 1, array $extra = []): int
    {
        $this->refuseInPublicRead();
        self::refuseCompanyColumn([is_string($column) ? $column : '' => null] + $extra);

        return parent::decrement($column, $amount, $extra);
    }

    /**
     * @param  array<string, float|int|numeric-string>  $columns
     * @param  array<string, mixed>  $extra
     */
    public function incrementEach(array $columns, array $extra = []): int
    {
        $this->refuseInPublicRead();
        self::refuseCompanyColumn($columns + $extra);

        return parent::incrementEach($columns, $extra);
    }

    /**
     * @param  array<string, float|int|numeric-string>  $columns
     * @param  array<string, mixed>  $extra
     */
    public function decrementEach(array $columns, array $extra = []): int
    {
        $this->refuseInPublicRead();
        self::refuseCompanyColumn($columns + $extra);

        return parent::decrementEach($columns, $extra);
    }

    /** Refused inside setter S8, like every write. */
    public function delete(): mixed
    {
        $this->refuseInPublicRead();

        return parent::delete();
    }

    /** Refused inside setter S8, like every write. */
    public function forceDelete(): mixed
    {
        $this->refuseInPublicRead();

        return parent::forceDelete();
    }

    /**
     * Setter S8 is a public page's read: nothing may be written while it is set (P2-04, DA-T4).
     * Inside setter S10 (a writer's write, P4 run 2) only the setter's tables may be written; the
     * row's story is checked on the model write (BelongsToCompany).
     */
    private function refuseInPublicRead(): void
    {
        $current = app(CurrentCompany::class);
        if ($current->readOnly()) {
            throw new CompanyMismatch('No write is allowed inside a public page read (setter S8).');
        }
        $current->guardWriterWrite($this->getModel()->getTable(), null);
    }

    /**
     * Fill or check company_id on every row. Accepts one row or a list of rows, like insert().
     *
     * @param  array<mixed>  $values
     * @return array<mixed>
     */
    private function guardRows(array $values): array
    {
        $this->refuseInPublicRead();
        $current = app(CurrentCompany::class)->require();
        if ($values === []) {
            return $values;
        }

        $single = ! array_is_list($values) || ! is_array(reset($values));
        $rows = $single ? [$values] : $values;
        foreach ($rows as $index => $row) {
            if (! is_array($row)) {
                throw new CompanyMismatch('Rows must be arrays.');
            }
            $given = $row['company_id'] ?? null;
            if ($given === null) {
                $row['company_id'] = $current;
            } elseif ($given !== $current) {
                throw new CompanyMismatch('A row cannot be written into another company than the current one.');
            }
            $rows[$index] = $row;
        }

        return $single ? $rows[0] : $rows;
    }

    /** @param  array<mixed>  $values */
    private static function refuseCompanyColumn(array $values): void
    {
        foreach (array_keys($values) as $key) {
            if (is_string($key) && self::isCompanyColumn($key)) {
                throw new CompanyMismatch('company_id cannot change.');
            }
        }
    }

    private static function isCompanyColumn(string $column): bool
    {
        return $column === 'company_id' || str_ends_with($column, '.company_id');
    }
}
