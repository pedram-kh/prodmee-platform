<?php

namespace App\Domain\Sicala\Conversations;

use App\Domain\Sicala\Services\Tool;
use App\Domain\Sicala\Services\ToolContext;
use App\Domain\Sicala\Services\ToolFailed;
use App\Domain\Sicala\Services\ToolRegistry;
use Illuminate\Validation\ValidationException;

/**
 * Runs one tool call with every check (P1-06, D3, C1): the tool must be usable here (door and
 * policy), its input must pass its rules, the person must be allowed this call (authorize(), P2-06),
 * and its action must succeed. Any failure is an outcome
 * with a reason, never an exception the model sees as text.
 */
final class ToolExecutor
{
    public function __construct(private readonly ToolRegistry $tools) {}

    /**
     * Checks a call without running it: the validated arguments, or a failure reason.
     *
     * @param  array<string, mixed>  $input
     * @return array{ok: true, tool: Tool, arguments: array<string, mixed>}|array{ok: false, reason: string, error: string}
     */
    public function check(string $name, array $input, ToolContext $context): array
    {
        $tool = $this->tools->find($name);
        if ($tool === null || ! $this->tools->usable($tool, $context)) {
            return ['ok' => false, 'reason' => 'policy', 'error' => 'tool_not_allowed'];
        }
        try {
            $arguments = $this->tools->validate($tool, $input);
        } catch (ValidationException $e) {
            return ['ok' => false, 'reason' => 'invalid', 'error' => substr('invalid_input:'.implode(',', array_keys($e->errors())), 0, 64)];
        }
        // P2-06 (D-C1, DC-2 = A): the route's policy for these arguments, before a card and at confirm.
        $refusal = $tool->authorize($arguments, $context);
        if ($refusal !== null) {
            return ['ok' => false, 'reason' => 'policy', 'error' => substr($refusal, 0, 64)];
        }

        return ['ok' => true, 'tool' => $tool, 'arguments' => $arguments];
    }

    /**
     * @param  array<string, mixed>  $arguments  validated
     * @return array{ok: true, result: array<string, mixed>}|array{ok: false, reason: string, error: string}
     */
    public function run(Tool $tool, array $arguments, ToolContext $context): array
    {
        try {
            return ['ok' => true, 'result' => $tool->run($arguments, $context)];
        } catch (ValidationException $e) {
            return ['ok' => false, 'reason' => 'invalid', 'error' => substr('invalid_input:'.implode(',', array_keys($e->errors())), 0, 64)];
        } catch (ToolFailed $e) {
            return ['ok' => false, 'reason' => $e->errorCode === 'forbidden' || $e->errorCode === 'role_not_allowed' ? 'policy' : 'error', 'error' => $e->errorCode];
        }
    }
}
