<?php

namespace App\Domain\Platform\Actions;

use App\Domain\Platform\Models\CompanyFile;
use App\Domain\Platform\Models\UserFile;
use App\Domain\Platform\Services\FileCollection;
use Illuminate\Database\Eloquent\Builder;

/**
 * The right table for a collection (P1 = A). Company files are read through the company scope
 * only, so a file of another company is simply not found (404).
 */
final class FileRows
{
    /** @return Builder<UserFile>|Builder<CompanyFile> */
    public static function query(FileCollection $collection): Builder
    {
        return $collection->ownedByCompany() ? CompanyFile::query() : UserFile::query();
    }

    public static function ownerId(UserFile|CompanyFile $file): string
    {
        return $file instanceof CompanyFile ? $file->company_id : $file->user_id;
    }
}
