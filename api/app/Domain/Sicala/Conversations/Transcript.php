<?php

namespace App\Domain\Sicala\Conversations;

use App\Domain\Sicala\Enums\MessageRole;
use App\Domain\Sicala\Enums\ToolRunStatus;
use App\Domain\Sicala\Http\Resources\TranscriptItemView;
use App\Domain\Sicala\Http\Resources\TranscriptRunView;
use App\Domain\Sicala\Models\Conversation;
use App\Domain\Sicala\Models\ToolRun;
use App\Domain\Sicala\Services\CardOrder;
use App\Domain\Sicala\Services\OpensPage;
use App\Domain\Sicala\Services\ToolContext;
use App\Domain\Sicala\Services\ToolRegistry;

/**
 * A conversation as the panel shows it (P1-06, C7): the person's texts and Sícala's replies, each
 * reply with its tool runs (status, and for a write the exact summary the card showed). Context
 * messages and raw tool results are not shown.
 */
final class Transcript
{
    public function __construct(private readonly Conversations $conversations, private readonly ToolRegistry $tools) {}

    /** @return list<TranscriptItemView> */
    public function items(Conversation $conversation, ToolContext $context): array
    {
        $runClass = $conversation::toolRunClass();
        /** @var array<string, list<ToolRun>> $runsByMessage */
        $runsByMessage = [];
        foreach ($runClass::query()->where('conversation_id', $conversation->id)->orderBy('created_at')->orderBy('id')->get() as $run) {
            $runsByMessage[$run->message_id][] = $run;
        }

        $items = [];
        foreach ($this->conversations->messages($conversation) as $message) {
            if ($message->role !== MessageRole::User && $message->role !== MessageRole::Assistant) {
                continue;
            }
            $text = '';
            $documents = [];
            foreach ($message->content as $block) {
                if (($block['type'] ?? null) === 'text' && is_string($block['text'] ?? null)) {
                    $text .= $block['text'];
                } elseif (($block['type'] ?? null) === Attachments::TYPE && is_string($block['document_id'] ?? null)) {
                    $documents[] = ['id' => $block['document_id'], 'name' => is_string($block['name'] ?? null) ? $block['name'] : ''];
                }
            }
            $runs = array_map(function (ToolRun $run) use ($context): TranscriptRunView {
                $tool = $this->tools->find($run->tool);

                return new TranscriptRunView(
                    id: $run->id,
                    tool: $run->tool,
                    risk: $run->risk,
                    status: $run->status->value,
                    reason: $run->reason,
                    error: $run->error_code,
                    // C6: the card as proposed; runs from before P2-06 are rendered from their arguments.
                    // P2-06 walk 1 (F2): rows in the fixed order (the stored jsonb keeps none).
                    summary: $run->risk !== 'write' ? [] : CardOrder::sort($run->summary ?? ($tool !== null ? $tool->summary($run->arguments, $context) : [])),
                    // P2-06 (DC-9): the button again, from the run's own result.
                    link: $tool instanceof OpensPage && $run->status === ToolRunStatus::Executed && is_array($run->result) ? $tool->link($run->result) : null,
                );
            }, $runsByMessage[$message->id] ?? []);
            if ($text === '' && $runs === []) {
                continue;
            }
            $items[] = new TranscriptItemView(
                id: $message->id,
                role: $message->role === MessageRole::User ? 'user' : 'assistant',
                text: $text,
                createdAt: $message->created_at->toIso8601String(),
                toolRuns: $runs,
                documents: $documents,
            );
        }

        return $items;
    }
}
