<?php

namespace App\Domain\Platform\Services;

use App\Domain\Platform\Actions\SwitchFlag;

/** The admin console's way to switch a flag (P1-07, D4): the same action as `feature:set`. */
final class FlagSwitcher
{
    public function __construct(private readonly SwitchFlag $switch) {}

    /** @return array{from: bool, to: bool} */
    public function switch(string $flag, bool $to, ?string $companyId, string $actorId): array
    {
        return ($this->switch)($flag, $to, $companyId, $actorId);
    }
}
