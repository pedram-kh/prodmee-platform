<?php

namespace App\Domain\Sicala\Models;

/**
 * A provider call in a personal conversation (scope U), billed to the person.
 */
class UserUsageEvent extends UsageEvent
{
    protected $table = 'user_usage_events';
}
