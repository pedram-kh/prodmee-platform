<?php

namespace App\Domain\Sicala\Services;

/**
 * CH-012 (H2c): a tool that exists only while its feature is on for the context (the content tools,
 * while `content.enabled` is on for the door). The registry neither offers it nor runs it otherwise,
 * so a card proposed before the flag went off is refused at confirm.
 */
interface GatedTool
{
    public function enabled(ToolContext $context): bool;
}
