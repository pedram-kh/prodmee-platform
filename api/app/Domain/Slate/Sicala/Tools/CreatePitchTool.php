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
 * Pitch one of the company's projects to one of its buyers (P2-06 C-S7): the same rules as POST
 * /sales/pitches (PitchRequest; the buyer named by its platform, as Sícala knows it), Sales' rule
 * (never a partner or an external; a project the person sees, the company's own), the same action.
 * The card names the project, the buyer and the status (C6).
 */
final class CreatePitchTool extends SlateWriteTool
{
    public function __construct(private readonly Sales $sales, private readonly ManageSales $manage, private readonly SlateTools $slate) {}

    public function name(): string
    {
        return 'create_pitch';
    }

    public function description(): string
    {
        return 'Propose pitching a project of the company to a buyer of its Sales (buyer: the platform name; add it first with add_buyer if it is new). Optionally status ('.implode(', ', Pitch::STATUSES).'; preparing by default), lastContactOn (YYYY-MM-DD) and nextStep. The person sees it and must confirm.';
    }

    public function schema(): array
    {
        return ['type' => 'object', 'additionalProperties' => false, 'required' => ['projectId', 'buyer'], 'properties' => [
            'projectId' => ['type' => 'string', 'description' => 'The project id'],
            'buyer' => ['type' => 'string', 'description' => 'The buyer\'s platform name'],
            'status' => ['type' => 'string', 'enum' => Pitch::STATUSES],
            'lastContactOn' => ['type' => 'string', 'description' => 'YYYY-MM-DD'],
            'nextStep' => ['type' => 'string', 'description' => 'The next step'],
        ]];
    }

    public function rules(): array
    {
        return [
            'projectId' => ['required', 'uuid'],
            'buyer' => ['required', 'string', 'max:120'],
            'status' => ['sometimes', 'string', Rule::in(Pitch::STATUSES)],
            'lastContactOn' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'nextStep' => ['sometimes', 'nullable', 'string', 'max:2000'],
        ];
    }

    public function authorize(array $arguments, ToolContext $context): ?string
    {
        if (! $this->sales->allowed()) {
            return 'forbidden';
        }
        $project = $this->sales->project(is_string($arguments['projectId'] ?? null) ? $arguments['projectId'] : '');

        return match (true) {
            $project === null => 'not_found',
            $project->trashed() => 'project_archived',
            $this->sales->buyerNamed(is_string($arguments['buyer'] ?? null) ? $arguments['buyer'] : '') === null => 'buyer_not_found',
            default => null,
        };
    }

    public function summary(array $arguments, ToolContext $context): array
    {
        $project = $this->sales->project(is_string($arguments['projectId'] ?? null) ? $arguments['projectId'] : '');
        $buyer = $this->sales->buyerNamed(is_string($arguments['buyer'] ?? null) ? $arguments['buyer'] : '');
        if ($project === null || $buyer === null) {
            return [];
        }
        $locale = $this->slate->locale($context);
        $card = ['project' => $project->title, 'buyer' => $buyer->platform, 'status' => (string) __('slate.pitch.'.(is_string($arguments['status'] ?? null) ? $arguments['status'] : 'preparing'), [], $locale)];
        if (is_string($arguments['nextStep'] ?? null) && trim($arguments['nextStep']) !== '') {
            $card['nextStep'] = trim($arguments['nextStep']);
        }

        return $card;
    }

    public function run(array $arguments, ToolContext $context): array
    {
        $project = $this->sales->project(is_string($arguments['projectId'] ?? null) ? $arguments['projectId'] : '') ?? throw new ToolFailed('not_found');
        $buyer = $this->sales->buyerNamed(is_string($arguments['buyer'] ?? null) ? $arguments['buyer'] : '') ?? throw new ToolFailed('buyer_not_found');
        /** @var array{status?: string, lastContactOn?: string|null, nextStep?: string|null} $fields */
        $fields = array_intersect_key($arguments, array_flip(['status', 'lastContactOn', 'nextStep']));
        $pitch = $this->slate->guard(fn () => $this->manage->createPitch($project, $buyer, $fields, $context->userId));

        return ['pitchId' => $pitch->id, 'status' => $pitch->status];
    }
}
