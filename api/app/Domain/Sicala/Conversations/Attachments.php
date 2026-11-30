<?php

namespace App\Domain\Sicala\Conversations;

use App\Domain\Platform\Services\DocumentFacts;
use App\Domain\Sicala\Services\DocumentBlocks;
use App\Domain\Slate\Services\ProjectDocuments;
use Illuminate\Validation\ValidationException;

/**
 * Documents in a conversation (P2-03 D11, C1, C2, C5). A person's message stores a reference block
 * per attached document, `prodmee_document` (its id, project and the name the person saw), never
 * its content. Every time a turn is sent the references in the history window are expanded: each
 * is checked again (the person may still see it, it still exists), then turned into blocks within
 * C1's budget, the most recently attached first (C2). A reference never reaches the model as it is:
 * one not sent becomes a short text in its place, so Sícala knows it did not read it.
 */
final class Attachments
{
    public const TYPE = 'prodmee_document';

    public function __construct(private readonly ProjectDocuments $documents, private readonly DocumentBlocks $blocks, private readonly ChatFiles $chatFiles) {}

    /**
     * The reference blocks for a new message, or a 422 when one cannot be read by this person.
     *
     * @param  list<string>  $documentIds
     * @return list<array<string, string>>
     */
    public function references(string $projectId, array $documentIds): array
    {
        $found = $this->documents->readable($projectId, array_values(array_unique($documentIds)));
        if ($found === null || count($found) !== count(array_unique($documentIds))) {
            throw ValidationException::withMessages(['documentIds' => __('slate.validation.document_upload')]);
        }

        return array_map(fn (array $d) => ['type' => self::TYPE, 'document_id' => $d['id'], 'project_id' => $projectId, 'name' => $d['title']], $found);
    }

    /**
     * The documents themselves, as Sícala would read them (P2-06 C-S4: the cost note), or a 422.
     *
     * @param  list<string>  $documentIds
     * @return list<array{id: string, title: string, file: DocumentFacts, collection?: string}>
     */
    public function documents(string $projectId, array $documentIds): array
    {
        $found = $this->documents->readable($projectId, array_values(array_unique($documentIds)));
        if ($found === null || count($found) !== count(array_unique($documentIds))) {
            throw ValidationException::withMessages(['documentIds' => __('slate.validation.document_upload')]);
        }

        return $found;
    }

    /**
     * The history with every reference expanded, the documents of the newest message not sent, and
     * those of the newest message sent in part (re-walk fix X4).
     *
     * @param  list<array{role: string, content: list<array<string, mixed>>}>  $messages
     * @return array{messages: list<array{role: string, content: list<array<string, mixed>>}>, notSent: list<array<string, string>>, cut: list<array<string, string>>}
     */
    public function expand(array $messages): array
    {
        // C2: the most recently attached first; a document attached twice counts at its latest place.
        $order = [];
        $newest = null;
        for ($i = count($messages) - 1; $i >= 0; $i--) {
            // The person's latest message: what it attached and was not sent is reported to them.
            if ($newest === null && $messages[$i]['role'] === 'user') {
                $newest = $i;
            }
            foreach ($messages[$i]['content'] as $block) {
                if (($block['type'] ?? null) === self::TYPE && is_string($block['document_id'] ?? null) && ! isset($order[$block['document_id']])) {
                    // P2-06 C-S5: a chat file names its conversation instead of a project.
                    $order[$block['document_id']] = ['project' => self::str($block['project_id'] ?? null), 'chat' => self::str($block['chat_conversation_id'] ?? null), 'name' => self::str($block['name'] ?? null), 'message' => $i];
                }
            }
        }
        if ($order === []) {
            return ['messages' => $messages, 'notSent' => [], 'cut' => []];
        }

        $byProject = [];
        $byChat = [];
        foreach ($order as $id => $ref) {
            if ($ref['chat'] !== '') {
                $byChat[$ref['chat']][] = (string) $id;
            } else {
                $byProject[$ref['project']][] = (string) $id;
            }
        }
        $readable = [];
        foreach ($byProject as $projectId => $ids) {
            foreach ($this->documents->readable((string) $projectId, $ids) ?? [] as $doc) {
                $readable[$doc['id']] = $doc;
            }
        }
        foreach ($byChat as $conversationId => $ids) {
            foreach ($this->chatFiles->readable((string) $conversationId, $ids) as $doc) {
                $readable[$doc['id']] = $doc;
            }
        }
        $candidates = [];
        foreach (array_keys($order) as $id) {
            if (isset($readable[$id])) {
                $candidates[] = $readable[$id];
            }
        }
        $limit = config('prodmee.sicala.documents.turn_blocks');
        $selection = $this->blocks->build($candidates, is_int($limit) ? $limit : 5);
        $reasons = [];
        foreach ($selection->skipped as $skip) {
            $reasons[$skip['id']] = $skip;
        }
        $cutById = [];
        foreach ($selection->cut as $c) {
            $cutById[$c['id']] = $c;
        }

        $notSent = [];
        $cut = [];
        $placed = [];
        foreach ($messages as $i => $message) {
            $content = [];
            foreach ($message['content'] as $block) {
                if (($block['type'] ?? null) !== self::TYPE) {
                    $content[] = $block;

                    continue;
                }
                $id = self::str($block['document_id'] ?? null);
                $name = self::str($block['name'] ?? null, 'document');
                if (($order[$id]['message'] ?? null) !== $i || isset($placed[$id])) {
                    $content[] = ['type' => 'text', 'text' => "[Document {$name}: attached again later in this conversation.]"];

                    continue;
                }
                $placed[$id] = true;
                if (isset($selection->byDocument[$id])) {
                    array_push($content, ...$selection->byDocument[$id]);
                    if ($i === $newest && isset($cutById[$id])) {
                        $cut[] = ['documentId' => $id, 'name' => $name, 'sent' => (string) $cutById[$id]['sent'], 'total' => (string) $cutById[$id]['total']];
                    }

                    continue;
                }
                $skip = isset($readable[$id]) ? ($reasons[$id] ?? ['reason' => 'not_readable']) : ['reason' => 'no_access'];
                $reason = $skip['reason'];
                $content[] = ['type' => 'text', 'text' => '[Document not sent this turn: '.$name.' — '.self::why($reason, $skip['pages'] ?? null, $skip['limit'] ?? null).']'];
                if ($i === $newest) {
                    $notSent[] = ['documentId' => $id, 'name' => $name, 'reason' => $reason]
                        + (isset($skip['pages'], $skip['limit']) ? ['pages' => (string) $skip['pages'], 'limit' => (string) $skip['limit']] : []);
                }
            }
            $messages[$i] = ['role' => $message['role'], 'content' => $content];
        }

        return ['messages' => $messages, 'notSent' => $notSent, 'cut' => $cut];
    }

    private static function str(mixed $value, string $default = ''): string
    {
        return is_string($value) ? $value : $default;
    }

    private static function why(string $reason, ?int $pages = null, ?int $limit = null): string
    {
        return match ($reason) {
            'over_turn_budget', 'over_block_limit' => "over this turn's limit. Ask to see it again to read it.",
            'too_many_pages' => $pages !== null && $limit !== null ? "{$pages} pages; Sícala reads up to {$limit}. The person can split it." : 'too large to read.',
            'too_large' => 'too large to read.',
            'unreadable' => 'its text could not be read.',
            'protected' => 'a password-protected PDF; not read.',
            'scanned' => 'a scanned PDF with no text layer; not read yet. It can be transcribed by AI on the project\'s documents (the person sees an estimate first).',
            'no_access', 'removed' => 'a document the person can no longer open.',
            default => 'a kind of file Sícala cannot read.',
        };
    }
}
