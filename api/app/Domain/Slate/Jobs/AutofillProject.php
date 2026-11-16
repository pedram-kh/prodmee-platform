<?php

namespace App\Domain\Slate\Jobs;

use App\Domain\Slate\Models\Project;
use App\Domain\Slate\Services\Autofill;
use App\Support\Tenancy\RunsInCompany;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/**
 * One auto-fill run (P2-03 D9, P10 = A): on the `ai` queue (its own supervisor, timeout 150 s, below
 * the `redis-ai` connection's retry_after of 180 s), in the project's company. Tried once: a failed
 * call is reported to the person, never repeated at their cost.
 */
final class AutofillProject implements RunsInCompany, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 1;

    public int $timeout = 140;

    public function __construct(
        private readonly string $companyId,
        private readonly string $projectId,
        private readonly string $userId,
        private readonly string $role,
        private readonly string $run,
    ) {
        $this->onQueue('ai');
    }

    public function companyId(): string
    {
        return $this->companyId;
    }

    public function handle(Autofill $autofill): void
    {
        $project = Project::query()->find($this->projectId);
        if ($project === null) {
            return;
        }
        $autofill->run($this->run, $project, $this->userId, $this->role);
    }
}
