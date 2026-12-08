<?php

namespace App\Domain\Sicala\Services;

use Illuminate\Contracts\Container\Container;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * The tools domains register (`sicala.tools` tag), and the checks every call goes through (P1-06,
 * D3): offered only when the door matches and allowed() is true; refused when called otherwise;
 * inputs validated like API requests.
 */
final class ToolRegistry
{
    public function __construct(private readonly Container $container) {}

    /** @return list<Tool> */
    public function all(): array
    {
        $tools = [];
        foreach ($this->container->tagged('sicala.tools') as $tool) {
            if ($tool instanceof Tool) {
                $tools[] = $tool;
            }
        }
        usort($tools, fn (Tool $a, Tool $b) => strcmp($a->name(), $b->name()));

        return $tools;
    }

    /** @return list<Tool> */
    public function offered(ToolContext $context): array
    {
        return array_values(array_filter($this->all(), fn (Tool $t) => $this->usable($t, $context)));
    }

    public function usable(Tool $tool, ToolContext $context): bool
    {
        // CH-012 (H2c): a gated tool (the content tools) only while its feature is on for the context.
        return in_array($context->door(), $tool->doors(), true) && (! $tool instanceof GatedTool || $tool->enabled($context)) && $tool->allowed($context);
    }

    public function find(string $name): ?Tool
    {
        foreach ($this->all() as $tool) {
            if ($tool->name() === $name) {
                return $tool;
            }
        }

        return null;
    }

    /**
     * The tool definitions sent to the model, in a stable order (part of the cached prefix).
     *
     * Not `strict`: strict mode rejects the length and range limits our schemas carry (minLength,
     * maxLength, minimum, maximum, maxItems) with a 400 before the model runs (found on Pedram's
     * walk, P1-06). The server validates every input with the API's own rules instead (validate()).
     *
     * @return list<array<string, mixed>>
     */
    public function definitions(ToolContext $context): array
    {
        return array_map(fn (Tool $t): array => [
            'name' => $t->name(),
            'description' => $t->description(),
            'input_schema' => $t->schema(),
        ], $this->offered($context));
    }

    /**
     * The validated arguments, only the keys the rules name.
     *
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     *
     * @throws ValidationException
     */
    public function validate(Tool $tool, array $input): array
    {
        /** @var array<string, mixed> $valid */
        $valid = Validator::make($input, $tool->rules())->validate();

        return $valid;
    }
}
