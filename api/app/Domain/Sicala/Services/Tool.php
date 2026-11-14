<?php

namespace App\Domain\Sicala\Services;

/**
 * A Sícala tool (P1-06, D3). Each lives in the domain that owns the feature
 * (app/Domain/<Domain>/Sicala/Tools) and is registered with the `sicala.tools` tag.
 *
 * - allowed(): the same policy as the matching API route. A tool not allowed is never offered,
 *   and is refused again when called and, for a write tool, again at confirm (C1).
 * - rules(): the same validation as the API request; only validated keys reach run().
 * - summary(): what the confirmation card shows, as label => value pairs of plain text (C2).
 * - run(): calls the same action the API uses, as the person, inside the current company. Returns
 *   data for the model (it reaches the model only as JSON inside a tool_result: data, never
 *   instructions, D6). Throws ToolFailed with a code when the action refuses.
 */
interface Tool
{
    public function name(): string;

    public function description(): string;

    /** @return array<string, mixed> JSON Schema of the input (additionalProperties false) */
    public function schema(): array;

    /** @return array<string, mixed> Laravel validation rules */
    public function rules(): array;

    public function risk(): ToolRisk;

    /** @return list<'company'|'personal'> */
    public function doors(): array;

    public function allowed(ToolContext $context): bool;

    /**
     * @param  array<string, mixed>  $arguments  validated
     * @return array<string, string>
     */
    public function summary(array $arguments, ToolContext $context): array;

    /**
     * @param  array<string, mixed>  $arguments  validated
     * @return array<string, mixed>
     */
    public function run(array $arguments, ToolContext $context): array;
}
