<?php

namespace App\Domain\Sicala\Services;

use App\Domain\Platform\Services\DocumentFacts;
use App\Domain\Sicala\Conversations\ChatFiles;

/**
 * What other domains may know of a Sícala conversation's files (P2-06 C-S5): place_file finds one
 * file of the conversation a call comes from, and marks it filed. Nothing else is reachable.
 */
final class ConversationFiles
{
    public function __construct(private readonly ChatFiles $files) {}

    /** A ready file of this conversation, or null. */
    public function find(?string $conversationId, mixed $fileId): ?DocumentFacts
    {
        return $conversationId === null || ! is_string($fileId) ? null : $this->files->find($conversationId, $fileId);
    }

    public function markFiled(string $conversationId, string $fileId): void
    {
        $this->files->markFiled($conversationId, $fileId);
    }
}
