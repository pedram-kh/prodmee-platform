<?php

namespace App\Domain\Content\Sicala;

use App\Domain\Content\Services\ContentGate;
use App\Domain\Sicala\Services\ToolContext;

/**
 * CH-012 (H2c): a content tool exists only while the marketplace is on for its door: the Content door
 * (the writer's) by the global value, the company door by the company's value.
 */
trait GatedByContent
{
    public function enabled(ToolContext $context): bool
    {
        $gate = app(ContentGate::class);

        return $context->door() === 'content' ? $gate->writers() : $gate->forCompany($context->companyId);
    }
}
