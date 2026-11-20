<?php

namespace App\Domain\Slate\Sicala\Tools;

use App\Domain\Sicala\Services\Tool;
use App\Domain\Sicala\Services\ToolContext;
use App\Domain\Sicala\Services\ToolFailed;
use App\Domain\Sicala\Services\ToolRisk;
use App\Domain\Slate\Actions\ManageComments;
use App\Domain\Slate\Actions\PartnerWrite;
use App\Domain\Slate\Models\Project;
use App\Domain\Slate\Sicala\SlateTools;
use Illuminate\Support\Facades\Gate;

/**
 * Post an internal comment on a project (P2-06 C-S2): the same rules as the comment route
 * (CommentRequest), the `comment` policy (the company, and a partner with edit; never an external),
 * the same action (ManageComments::add) and, for a partner with edit, setter S7. The comment is
 * posted as the person. The card shows the text (C6).
 */
final class AddProjectCommentTool implements Tool
{
    public function __construct(private readonly SlateTools $slate, private readonly ManageComments $comments, private readonly PartnerWrite $writes) {}

    public function name(): string
    {
        return 'add_project_comment';
    }

    public function description(): string
    {
        return 'Propose posting an internal comment on a project, in the person\'s name (never shown outside the company). The person sees the text and must confirm.';
    }

    public function schema(): array
    {
        return ['type' => 'object', 'additionalProperties' => false, 'required' => ['projectId', 'body'], 'properties' => [
            'projectId' => ['type' => 'string', 'description' => 'The project id'],
            'body' => ['type' => 'string', 'description' => 'The comment'],
        ]];
    }

    public function rules(): array
    {
        return ['projectId' => ['required', 'string', 'max:36'], 'body' => ['required', 'string', 'max:5000', 'regex:/\S/']];
    }

    public function risk(): ToolRisk
    {
        return ToolRisk::Write;
    }

    public function doors(): array
    {
        return ['company'];
    }

    /** People of a company (a partner too, refused per project by authorize()); never an external. */
    public function allowed(ToolContext $context): bool
    {
        return in_array($context->role, ['owner', 'admin', 'member'], true) && Gate::forUser($context->user)->allows('viewAny', Project::class);
    }

    public function authorize(array $arguments, ToolContext $context): ?string
    {
        return $this->slate->refusal($arguments['projectId'] ?? null, 'comment', $context);
    }

    public function summary(array $arguments, ToolContext $context): array
    {
        $project = $this->slate->project($arguments['projectId'] ?? null, $context);

        return $project === null ? [] : ['project' => $project->title, 'comment' => is_string($arguments['body'] ?? null) ? $arguments['body'] : ''];
    }

    public function run(array $arguments, ToolContext $context): array
    {
        $project = $this->slate->project($arguments['projectId'] ?? null, $context) ?? throw new ToolFailed('not_found');
        $body = is_string($arguments['body'] ?? null) ? $arguments['body'] : '';
        $comment = $this->slate->guard(fn () => $this->writes->run($project, fn () => $this->comments->add($project, $body, $context->userId)));

        return ['projectId' => $project->id, 'commentId' => $comment->id];
    }
}
