<?php

namespace App\Domain\Sicala\Provider;

use Generator;
use RuntimeException;

/**
 * The scripted model (P1-06, D13; P1 = A). Bound in every automated test and in the e2e API; never in
 * a real environment (the binding requires APP_ENV testing or a SICALA_FAKE_SCRIPT, see
 * SicalaServiceProvider). It never makes a network call.
 *
 * A turn is a list of blocks: ['text' => '…'] or ['tool' => 'name', 'input' => [...]], with
 * optional 'usage' (token counts) and 'stop' (stop reason). Two ways to script:
 * - queue(): turns returned in order (unit and feature tests);
 * - rules: [{match: regex, turns: [...]}] from a JSON file (e2e). A chat call answers with the first
 *   rule matching the latest user text; the turn is the number of assistant messages already sent
 *   since that text, so a reply after a confirmed tool continues the same rule.
 * A turn ['fail' => reason] throws ProviderFailed with that reason instead of answering.
 * Title calls (purpose `title`) answer from titles() or "Fake title", without using the queue.
 * Every request is recorded, so tests can check what reached the model.
 */
final class FakeProvider implements ModelProvider
{
    /** @var list<array<string, mixed>> */
    private array $queue = [];

    /** @var list<array{match: string, turns: list<array<string, mixed>>}> */
    private array $rules = [];

    /** @var list<string> */
    private array $titles = [];

    /** @var list<ProviderRequest> */
    public array $requests = [];

    public ?ProviderFailed $failWith = null;

    /** @param  array<string, mixed>  ...$turns */
    public function queue(array ...$turns): self
    {
        foreach ($turns as $turn) {
            $this->queue[] = $turn;
        }

        return $this;
    }

    public function titles(string ...$titles): self
    {
        $this->titles = array_values($titles);

        return $this;
    }

    public static function fromFile(string $path): self
    {
        $json = file_get_contents($path);
        $data = is_string($json) ? json_decode($json, true) : null;
        if (! is_array($data) || ! is_array($data['rules'] ?? null)) {
            throw new RuntimeException('SICALA_FAKE_SCRIPT is not a valid script.');
        }
        $fake = new self;
        /** @var list<array{match: string, turns: list<array<string, mixed>>}> $rules */
        $rules = $data['rules'];
        $fake->rules = $rules;

        return $fake;
    }

    public function stream(ProviderRequest $request): Generator
    {
        $this->requests[] = $request;
        if ($this->failWith !== null) {
            throw $this->failWith;
        }

        if ($request->purpose === 'title') {
            $title = array_shift($this->titles) ?? 'Fake title';
            yield $title;

            return new ProviderResult([['type' => 'text', 'text' => $title]], 'end_turn', new TokenUsage(inputTokens: 120, outputTokens: 6), $request->model);
        }

        $turn = $this->nextTurn($request);
        // A scripted failure: ['fail' => 'bad_request'] fails this call (walk fixes, item 2).
        if (is_string($turn['fail'] ?? null)) {
            throw new ProviderFailed($turn['fail']);
        }
        // CH-006: ['pause' => seconds] waits before answering, beating every 250 ms (as a real model's
        // events do), so a slow reply can be scripted (the image smoke test's long stream).
        $pause = is_numeric($turn['pause'] ?? null) ? (float) $turn['pause'] : 0.0;
        for ($until = microtime(true) + $pause; microtime(true) < $until;) {
            usleep(250_000);
            yield '';
        }
        $content = [];
        $n = 0;
        /** @var list<array<string, mixed>> $blocks */
        $blocks = is_array($turn['blocks'] ?? null) ? $turn['blocks'] : [];
        foreach ($blocks as $block) {
            if (is_string($block['text'] ?? null)) {
                // Streamed in two pieces, as a real model streams in many.
                $text = $block['text'];
                $half = intdiv(mb_strlen($text), 2);
                foreach ([mb_substr($text, 0, $half), mb_substr($text, $half)] as $piece) {
                    if ($piece !== '') {
                        yield $piece;
                    }
                }
                $content[] = ['type' => 'text', 'text' => $text];
            } elseif (is_string($block['tool'] ?? null)) {
                $n++;
                // Unique like a real call id: the e2e API builds a new fake for every request.
                $content[] = ['type' => 'tool_use', 'id' => 'toolu_fake_'.bin2hex(random_bytes(8)), 'name' => $block['tool'], 'input' => is_array($block['input'] ?? null) ? $block['input'] : []];
            }
        }
        $stop = is_string($turn['stop'] ?? null) ? $turn['stop'] : ($n > 0 ? 'tool_use' : 'end_turn');
        if ($stop === 'refusal') {
            throw new ProviderFailed('refused');
        }
        /** @var array<string, int> $u */
        $u = is_array($turn['usage'] ?? null) ? $turn['usage'] : [];

        return new ProviderResult($content, $stop, new TokenUsage(
            inputTokens: $u['input'] ?? 100,
            outputTokens: $u['output'] ?? 20,
            cacheReadTokens: $u['cache_read'] ?? 0,
            cacheWrite5mTokens: $u['cache_write_5m'] ?? 0,
            cacheWrite1hTokens: $u['cache_write_1h'] ?? 0,
        ), $request->model);
    }

    /**
     * @param  array<array-key, mixed>  $turn
     * @param  array<int|string, string>  $captures
     * @return array<string, mixed>
     */
    private static function filled(array $turn, array $captures): array
    {
        $out = [];
        foreach ($turn as $key => $value) {
            $out[(string) $key] = self::fill($value, $captures);
        }

        return $out;
    }

    /** @param  array<int|string, string>  $captures */
    private static function fill(mixed $value, array $captures): mixed
    {
        if (is_array($value)) {
            return array_map(fn (mixed $v) => self::fill($v, $captures), $value);
        }
        if (is_string($value) && preg_match('/^\$(\d+)$/', $value, $n) === 1 && isset($captures[(int) $n[1]])) {
            return trim($captures[(int) $n[1]]);
        }

        return $value;
    }

    /** @return array<string, mixed> */
    private function nextTurn(ProviderRequest $request): array
    {
        if ($this->rules === []) {
            return array_shift($this->queue) ?? ['blocks' => [['text' => '(no scripted reply)']]];
        }

        // The latest user text, and how many assistant messages followed it.
        $text = '';
        $after = 0;
        foreach (array_reverse($request->messages) as $message) {
            if (($message['role'] ?? null) === 'assistant') {
                $after++;

                continue;
            }
            if (($message['role'] ?? null) === 'user' && is_array($message['content'] ?? null)) {
                // The person's own text is the message's last text block (P2-03: attached documents
                // and their "Attached document:" labels come before it).
                foreach (array_reverse($message['content']) as $block) {
                    if (is_array($block) && ($block['type'] ?? null) === 'text' && is_string($block['text'] ?? null)) {
                        $text = $block['text'];
                        break 2;
                    }
                }
            }
        }
        foreach ($this->rules as $rule) {
            if (preg_match('/'.$rule['match'].'/iu', $text, $captures) === 1) {
                // P2-06 C-S8: a tool input's "$1", "$2" … are the match's groups (ids the e2e names).
                return self::filled($rule['turns'][$after] ?? ['blocks' => [['text' => 'Done.']]], $captures);
            }
        }

        return ['blocks' => [['text' => 'I can help with your profile and your team.']]];
    }
}
