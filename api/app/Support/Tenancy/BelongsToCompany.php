<?php

namespace App\Support\Tenancy;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Query\Builder;

/**
 * For every company-owned model (P1-02, D3; tenancy.md contract 2):
 * - queries are limited to the current company, and throw without one (CompanyScope);
 * - creating fills company_id from the current company and refuses a different one;
 * - company_id never changes after creation;
 * - bulk writes (insert, upsert, update…) go through CompanyBuilder, which applies the same rules
 *   without relying on model events (P1-02 review F1);
 * - inside setter S10 (a writer's write, P4 run 2) every create, update and delete is checked against
 *   the setter's tables and story (CurrentCompany::guardWriterWrite). A model whose row names its
 *   story only through a parent (an offer's message) says so with `writerStoryOfRow()`.
 *
 * Lives in Support, not in a domain, so every domain can use it (STANDARDS §5.1).
 *
 * @property string $company_id
 */
trait BelongsToCompany
{
    public static function bootBelongsToCompany(): void
    {
        static::addGlobalScope(new CompanyScope);

        static::creating(function (Model $model): void {
            $current = app(CurrentCompany::class)->require();
            $given = $model->getAttribute('company_id');

            if ($given === null) {
                $model->setAttribute('company_id', $current);
            } elseif ($given !== $current) {
                throw new CompanyMismatch('A row cannot be created in another company than the current one.');
            }
            self::guardWriter($model);
        });

        static::updating(function (Model $model): void {
            if ($model->isDirty('company_id')) {
                throw new CompanyMismatch('company_id cannot change.');
            }
            self::guardWriter($model);
        });

        static::deleting(function (Model $model): void {
            self::guardWriter($model);
        });
    }

    /** Setter S10's check of one model write (nothing outside S10). */
    private static function guardWriter(Model $model): void
    {
        $current = app(CurrentCompany::class);
        if ($current->writerStoryId() === null) {
            return;
        }
        $story = method_exists($model, 'writerStoryOfRow') ? $model->writerStoryOfRow() : null;
        $current->guardWriterWrite($model->getTable(), $model->getAttributes(), is_string($story) ? $story : null);
    }

    /**
     * Every query on a company-owned model uses CompanyBuilder (review F1).
     *
     * @param  Builder  $query
     * @return CompanyBuilder<static>
     */
    public function newEloquentBuilder($query): CompanyBuilder
    {
        /** @var CompanyBuilder<static> $builder */
        $builder = new CompanyBuilder($query);

        return $builder;
    }
}
