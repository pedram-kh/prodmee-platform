<?php

namespace App\Domain\Slate\Services;

use App\Domain\Slate\Models\CompanyProjectFormat;
use App\Domain\Slate\Models\CompanyProjectGenre;
use App\Domain\Slate\Models\Project;

/**
 * What other domains may read about projects (STANDARDS §5.1), inside the current company.
 */
final class Projects
{
    /**
     * Titles of projects of the current company, archived included (the company activity page names
     * a project when it is read, P1-05 D2).
     *
     * @param  list<string>  $ids
     * @return array<string, string> id => title
     */
    public function titles(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        /** @var array<string, string> $titles */
        $titles = Project::query()->withTrashed()->whereIn('id', $ids)->pluck('title', 'id')->all();

        return $titles;
    }

    /**
     * Names of the current company's own formats and genres (activity rows hold their ids).
     *
     * @param  list<string>  $ids
     * @return array<string, string> id => name
     */
    public function optionNames(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        /** @var array<string, string> $names */
        $names = CompanyProjectFormat::query()->whereIn('id', $ids)->pluck('name', 'id')->all()
            + CompanyProjectGenre::query()->whereIn('id', $ids)->pluck('name', 'id')->all();

        return $names;
    }
}
