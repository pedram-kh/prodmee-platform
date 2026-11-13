<?php

namespace App\Domain\Tenancy\Actions;

use App\Domain\Platform\Services\Files;
use App\Domain\Platform\Services\ImageUrls;
use App\Domain\Tenancy\Models\Company;
use Illuminate\Support\Facades\DB;

/**
 * A company's logo (P1-04, D6, P11 = A). The upload runs inside the company (company_files); when
 * it is ready the logo is set and the previous one soft-deleted (pruned after 30 days, C2).
 */
final class CompanyLogo
{
    public const COLLECTION = 'company_logo';

    public function __construct(private readonly Files $files) {}

    /** Registered with Files: runs in the processing job, inside the logo's company. */
    public function ready(string $fileId, string $companyId): void
    {
        $previous = DB::transaction(function () use ($fileId, $companyId): ?string {
            $company = Company::query()->lockForUpdate()->findOrFail($companyId);
            $previous = $company->logo_file_id;
            $company->logo_file_id = $fileId;
            $company->save();

            return $previous;
        });
        if ($previous !== null && $previous !== $fileId) {
            $this->files->remove(self::COLLECTION, $previous);
        }
    }

    public function remove(Company $company): void
    {
        $previous = $company->logo_file_id;
        if ($previous === null) {
            return;
        }
        $company->logo_file_id = null;
        $company->save();
        $this->files->remove(self::COLLECTION, $previous);
    }

    public function urls(Company $company): ?ImageUrls
    {
        return self::urlsOf($this->files, $company->id, $company->logo_file_id);
    }

    public static function urlsOf(Files $files, string $companyId, ?string $logoFileId): ?ImageUrls
    {
        return $logoFileId === null ? null : $files->imageUrlsOfReadyFile(self::COLLECTION, $companyId, $logoFileId);
    }

    /**
     * Which of these files are some company's logo (files:prune never removes them, C2).
     *
     * @param  list<string>  $fileIds
     * @return list<string>
     */
    public function inUse(array $fileIds): array
    {
        /** @var list<string> $ids */
        $ids = Company::query()->whereIn('logo_file_id', $fileIds)->pluck('logo_file_id')->all();

        return $ids;
    }
}
