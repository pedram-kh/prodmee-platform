<?php

namespace App\Domain\Slate\Sicala\Tools;

use App\Domain\Sicala\Services\ToolContext;
use App\Domain\Sicala\Services\ToolFailed;
use App\Domain\Slate\Actions\ManageSales;
use App\Domain\Slate\Models\Pitch;
use App\Domain\Slate\Services\Sales;
use App\Domain\Slate\Sicala\SlateTools;
use Illuminate\Validation\Rule;

/**
 * Move a pitch to another status (P2-06 C-S7): the pitch of a project to a buyer (named by its
 * platform), Sales' rule, the same action as PATCH /sales/pitches/{id}. The card shows the status
 * old → new (C6).
 */
final class UpdatePitchStatusTool extends SlateWriteTool
{
    public function __construct(private readonly Sales $sales, private readonly ManageSales $manage, private readonly SlateTools $slate) {}

    public function name(): string
    {
        return 'update_pitch_status';
    }

    public function description(): string
    {
        return 'Propose moving the pitch of a project to a buyer (its platform name) to another status: '.implode(', ', Pitch::STATUSES).'. Optionally the next step. The person sees old → new and must confirm.';
    }

    public function schema(): array
    {
        return ['type' => 'object', 'additionalProperties' => false, 'required' => ['projectId', 'buyer', 'status'], 'properties' => [
            'projectId' => ['type' => 'string', 'description' => 'The project id'],
            'buyer' => ['type' => 'string', 'description' => 'The buyer\'s platform name'],
            'status' => ['type' => 'string', 'enum' => Pitch::STATUSES],
            'nextStep' => ['type' => 'string', 'description' => 'The next step'],
        ]];
    }

    public function rules(): array
    {
        return [
            'projectId' => ['required', 'uuid'],
            'buyer' => ['required', 'string', 'max:120'],
            'status' => ['required', 'string', Rule::in(Pitch::STATUSES)],
            'nextStep' => ['sometimes', 'nullable', 'string', 'max:2000'],
        ];
    }

    public function authorize(array $arguments, ToolContext $context): ?string
    {
        if (! $this->sales->allowed()) {
            return 'forbidden';
        }

        return $this->pitch($arguments) === null ? 'pitch_not_found' : null;
    }

    public function summary(array $arguments, ToolContext $context): array
    {
        $pitch = $this->pitch($arguments);
        $project = $this->sales->project(is_string($arguments['projectId'] ?? null) ? $arguments['projectId'] : '');
        if ($pitch === null || $project === null) {
            return [];
        }
        $locale = $this->slate->locale($context);
        $label = fn (string $s) => (string) __('slate.pitch.'.$s, [], $locale);

        return ['project' => $project->title, 'buyer' => is_string($arguments['buyer'] ?? null) ? $arguments['buyer'] : '', 'status' => SlateTools::change($label($pitch->status), $label(is_string($arguments['status'] ?? null) ? $arguments['status'] : $pitch->status))];
    }

    public function run(array $arguments, ToolContext $context): array
    {
        $pitch = $this->pitch($arguments) ?? throw new ToolFailed('pitch_not_found');
        $project = $this->sales->project($pitch->project_id) ?? throw new ToolFailed('not_found');
        /** @var array{status?: string, nextStep?: string|null} $fields */
        $fields = array_intersect_key($arguments, array_flip(['status', 'nextStep']));
        $updated = $this->slate->guard(fn () => $this->manage->updatePitch($pitch, $project, null, $fields, $context->userId));

        return ['pitchId' => $updated->id, 'status' => $updated->status];
    }

    /** @param  array<string, mixed>  $arguments */
    private function pitch(array $arguments): ?Pitch
    {
        $buyer = $this->sales->buyerNamed(is_string($arguments['buyer'] ?? null) ? $arguments['buyer'] : '');
        $projectId = is_string($arguments['projectId'] ?? null) ? $arguments['projectId'] : '';

        return $buyer === null || $this->sales->project($projectId) === null ? null : $this->sales->pitches()->where('pitches.project_id', $projectId)->where('pitches.buyer_id', $buyer->id)->first();
    }
}
