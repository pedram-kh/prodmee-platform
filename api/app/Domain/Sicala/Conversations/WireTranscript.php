<?php

namespace App\Domain\Sicala\Conversations;

/**
 * The history as the Messages API accepts it, whatever happened while it was stored (walk fixes,
 * item 2). Applied to every request's messages (Conversations::history), so a turn that failed
 * half-way never makes the next message fail too.
 *
 * - Every tool_use gets a tool_result in the next message. A call left without one (a turn that
 *   failed between the model's answer and the results, a proposal that expired before anyone
 *   decided) gets an error result that says nothing was recorded and nothing changed.
 * - A tool_result whose call is not in the message just before it (the history window cut the call
 *   off) is dropped.
 * - tool_result blocks come first in their message, as the API requires.
 * - Empty text blocks are dropped (the API rejects them), and a message left empty with them.
 *
 * Nothing stored is changed: this is how the history is sent, not a rewrite of it.
 */
final class WireTranscript
{
    /**
     * @param  list<array{role: string, content: list<array<string, mixed>>}>  $messages
     * @return list<array{role: string, content: list<array<string, mixed>>}>
     */
    public static function repair(array $messages): array
    {
        $out = [];
        /** @var list<string> $pending tool_use ids of the last assistant message without results yet */
        $pending = [];

        foreach ($messages as $message) {
            $content = array_values(array_filter(
                $message['content'],
                fn (array $b): bool => ! (($b['type'] ?? null) === 'text' && ($b['text'] ?? '') === ''),
            ));

            if ($message['role'] === 'user') {
                $results = [];
                $answered = [];
                $rest = [];
                foreach ($content as $block) {
                    if (($block['type'] ?? null) === 'tool_result') {
                        $id = $block['tool_use_id'] ?? null;
                        if (in_array($id, $pending, true)) {
                            $results[] = $block;
                            $answered[] = $id;
                        }
                    } else {
                        $rest[] = $block;
                    }
                }
                foreach ($pending as $id) {
                    if (! in_array($id, $answered, true)) {
                        $results[] = self::missing($id);
                    }
                }
                $pending = [];
                $content = [...$results, ...$rest];
            } elseif ($pending !== []) {
                // An assistant or system message where the results should have been.
                $out[] = ['role' => 'user', 'content' => array_map(self::missing(...), $pending)];
                $pending = [];
            }

            if ($content === []) {
                continue;
            }
            if ($message['role'] === 'assistant') {
                foreach ($content as $block) {
                    if (($block['type'] ?? null) === 'tool_use' && is_string($block['id'] ?? null)) {
                        $pending[] = $block['id'];
                    }
                }
            }
            $out[] = ['role' => $message['role'], 'content' => $content];
        }

        if ($pending !== []) {
            $out[] = ['role' => 'user', 'content' => array_map(self::missing(...), $pending)];
        }

        return $out;
    }

    /** @return array<string, mixed> */
    private static function missing(string $toolUseId): array
    {
        return [
            'type' => 'tool_result',
            'tool_use_id' => $toolUseId,
            'content' => (string) json_encode(['status' => 'not_completed', 'reason' => 'No result was recorded for this call. Nothing was changed.']),
            'is_error' => true,
        ];
    }
}
