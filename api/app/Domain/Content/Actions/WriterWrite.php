<?php

namespace App\Domain\Content\Actions;

use App\Domain\Content\Models\WriterProfile;
use App\Support\Tenancy\CurrentCompany;
use Closure;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * Every write a writer makes into a company (P4 run 2, Clearance Q1): the only caller of setter
 * S10. The caller has already re-read the offer or request `FOR UPDATE` inside the open transaction,
 * through tenancy X1 or X2 (its story's writer the caller), and passes that row's company and story.
 * Inside, only the setter's tables and that story's rows may be written (CurrentCompany guards each
 * write). The writer's own account log is written by the caller after this returns (S10 has ended).
 */
final class WriterWrite
{
    public function __construct(private readonly CurrentCompany $current) {}

    /**
     * @template TReturn
     *
     * @param  Closure(): TReturn  $write
     * @return TReturn
     */
    public function run(string $companyId, WriterProfile $writer, string $storyId, Closure $write): mixed
    {
        if (DB::transactionLevel() < 1) {
            throw new LogicException("A writer's write runs inside the transaction that re-read its row (setter S10).");
        }

        return $this->current->asWriter($companyId, $writer->user_id, $storyId, $write);
    }
}
