<?php

namespace App\Domain\Identity\Jobs;

use App\Domain\Identity\Actions\IssueSignupCode;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/**
 * P4: dispatched for every sign-up request, known email or not (as SendLoginCode). The payload holds
 * the normalised email for the seconds it waits in Redis (pii-map: queue payload).
 */
final class SendSignupCode implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 3;

    public function __construct(public readonly string $email, public readonly string $locale)
    {
        $this->onQueue('critical');
    }

    public function handle(IssueSignupCode $issue): void
    {
        $issue($this->email, $this->locale);
    }
}
