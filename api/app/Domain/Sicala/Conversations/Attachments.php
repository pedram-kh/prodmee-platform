<?php

namespace App\Domain\Sicala\Conversations;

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

    public function __construct(private readonly ProjectDocuments $documents, private readonly DocumentBlocks $blocks) {}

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
     * The history with every reference expanded, and the documents of the newest message not sent.
     *
     * @param  list<array{role: string, content: list<array<string, mixed>>}>  $messages
     * @return array{messages: list<array{role: string, content: list<array<string, mixed>>}>, notSent: list<array{documentId: string, name: string, reason: string}>}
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
                    $order[$block['document_id']] = ['project' => self::str($block['project_id'] ?? null), 'name' => self::str($block['name'] ?? null), 'message' => $i];
                }
            }
        }
        if ($order === []) {
            return ['messages' => $messages, 'notSent' => []];
        }

        $byProject = [];
        foreach ($order as $id => $ref) {
            $byProject[$ref['project']][] = (string) $id;
        }
        $readable = [];
        foreach ($byProject as $projectId => $ids) {
            foreach ($this->documents->readable($projectId, $ids) ?? [] as $doc) {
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
            $reasons[$skip['id']] = $skip['reason'];
        }

        $notSent = [];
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

                    continue;
                }
                $reason = isset($readable[$id]) ? ($reasons[$id] ?? 'not_readable') : 'no_access';
                $content[] = ['type' => 'text', 'text' => '[Document not sent this turn: '.$name.' — '.self::why($reason).']'];
                if ($i === $newest) {
                    $notSent[] = ['documentId' => $id, 'name' => $name, 'reason' => $reason];
                }
            }
            $messages[$i] = ['role' => $message['role'], 'content' => $content];
        }

        return ['messages' => $messages, 'notSent' => $notSent];
    }

    private static function str(mixed $value, string $default = ''): string
    {
        return is_string($value) ? $value : $default;
    }

    private static function why(string $reason): string
    {
        return match ($reason) {
            'over_turn_budget' => "over this turn's limit. Ask to see it again to read it.",
            'too_large', 'too_many_pages' => 'too large to read.',
            'unreadable' => 'its text could not be read.',
            'no_access', 'removed' => 'a document the person can no longer open.',
            default => 'a kind of file Sícala cannot read.',
        };
    }
}
