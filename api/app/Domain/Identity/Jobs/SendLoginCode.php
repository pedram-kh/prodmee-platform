<?php

namespace App\Domain\Identity\Jobs;

use App\Domain\Identity\Actions\IssueLoginCode;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/**
 * Dispatched for every code request, known email or not (P1-01, inventory I4). The payload holds
 * the normalised email for the seconds it waits in Redis (pii-map: queue payload).
 */
final class SendLoginCode implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 3;

    public function __construct(public readonly string $email) {}

    public function handle(IssueLoginCode $issue): void
    {
        $issue($this->email);
    }
}
