<?php

namespace App\Domain\Sicala\Provider;

/**
 * A finished call: the assistant's content blocks in wire format (text, thinking with its
 * signature, redacted_thinking, tool_use), kept exactly so they can be sent back unchanged.
 */
final readonly class ProviderResult
{
    /** @param  list<array<string, mixed>>  $content */
    public function __construct(
        public array $content,
        public string $stopReason,
        public TokenUsage $usage,
        public string $model,
    ) {}

    /** @return list<array{id: string, name: string, input: array<string, mixed>}> */
    public function toolUses(): array
    {
        $uses = [];
        foreach ($this->content as $block) {
            if (($block['type'] ?? null) === 'tool_use' && is_string($block['id'] ?? null) && is_string($block['name'] ?? null)) {
                /** @var array<string, mixed> $input */
                $input = is_array($block['input'] ?? null) ? $block['input'] : [];
                $uses[] = ['id' => $block['id'], 'name' => $block['name'], 'input' => $input];
            }
        }

        return $uses;
    }

    public function text(): string
    {
        $text = '';
        foreach ($this->content as $block) {
            if (($block['type'] ?? null) === 'text' && is_string($block['text'] ?? null)) {
                $text .= $block['text'];
            }
        }

        return $text;
    }
}
