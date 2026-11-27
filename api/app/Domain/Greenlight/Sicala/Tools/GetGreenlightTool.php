<?php

namespace App\Domain\Greenlight\Sicala\Tools;

use App\Domain\Greenlight\Services\Intake;
use App\Domain\Greenlight\Services\PipelineView;
use App\Domain\Greenlight\Services\Rules;
use App\Domain\Greenlight\Sicala\GreenlightTools;
use App\Domain\Sicala\Services\Tool;
use App\Domain\Sicala\Services\ToolContext;
use App\Domain\Sicala\Services\ToolFailed;
use App\Domain\Sicala\Services\ToolRisk;

/**
 * One project's greenlight pipeline (P3 Part B, read; the prototype's read context L2853–L2865): the
 * route's view (GreenlightAccess, C1: the project's title, format and genre only), with labels in the
 * person's language, votes and notes by name, and what the person may do. Read only.
 */
final class GetGreenlightTool implements Tool
{
    public function __construct(private readonly GreenlightTools $gl, private readonly PipelineView $view) {}

    public function name(): string
    {
        return 'get_greenlight';
    }

    public function description(): string
    {
        return 'Read one project\'s greenlight pipeline (the committee process: '.implode(' → ', Rules::stages()).'): its stage, status (open, greenlit, or passed = not approved), round, the intake form\'s answers and what is missing, '
            .'approvers, the committee, the current vote (who voted what) and tally, the four quadrants\' scores and notes, the 22-item check-list, notes, the decision log, and what the person may do (run, vote, decide). '
            .'Rules: at Initial review and Gut-check one yes passes; at Quadrant and Committee yes must outnumber no; abstentions are left out; a tie is not approved.';
    }

    public function schema(): array
    {
        return ['type' => 'object', 'additionalProperties' => false, 'required' => ['projectId'], 'properties' => [
            'projectId' => ['type' => 'string', 'description' => 'The project id'],
        ]];
    }

    public function rules(): array
    {
        return ['projectId' => ['required', 'string', 'max:36']];
    }

    public function risk(): ToolRisk
    {
        return ToolRisk::Read;
    }

    public function doors(): array
    {
        return ['company'];
    }

    public function allowed(ToolContext $context): bool
    {
        return GreenlightTools::offered($context);
    }

    public function authorize(array $arguments, ToolContext $context): ?string
    {
        return $this->gl->pipeline($arguments['projectId'] ?? null) === null ? 'not_found' : null;
    }

    public function summary(array $arguments, ToolContext $context): array
    {
        return [];
    }

    public function run(array $arguments, ToolContext $context): array
    {
        $p = $this->gl->pipeline($arguments['projectId'] ?? null) ?? throw new ToolFailed('not_found');
        $locale = $this->gl->locale($context);
        $data = $this->view->of($p);
        $can = $data['can'];
        $pipeline = $data['pipeline'];
        if (! is_array($pipeline)) {
            return ['project' => $data['project'], 'started' => false, 'can' => $can];
        }
        $label = fn (string $group, mixed $code) => $this->gl->label($group, is_string($code) ? $code : null, $locale);
        $names = fn (mixed $people) => array_values(array_map(fn (array $x) => is_string($x['name'] ?? null) ? $x['name'] : '', is_array($people) ? array_filter($people, 'is_array') : []));
        /** @var array<string, mixed> $intake */
        $intake = $pipeline['intake'];
        /** @var array<string, string> $fields */
        $fields = (array) $intake['fields'];
        $answers = [];
        foreach ($fields as $key => $value) {
            $answers[$label('intake', $key)] = $value;
        }
        $missing = array_values(array_map(fn (string $k) => $label('intake', $k), array_filter(Intake::required(), fn (string $k) => trim($fields[$k] ?? '') === '')));
        /** @var array<string, mixed> $checklist */
        $checklist = $pipeline['checklist'];
        /** @var list<array<string, mixed>> $items */
        $items = $checklist['items'];
        /** @var list<array<string, mixed>> $quadrants */
        $quadrants = $pipeline['quadrants'];
        /** @var list<array<string, mixed>> $pool */
        $pool = $pipeline['pool'];
        /** @var list<array<string, mixed>> $log */
        $log = $pipeline['log'];
        /** @var array<string, mixed> $approvers */
        $approvers = $pipeline['approvers'];
        /** @var list<array<string, mixed>> $notes */
        $notes = $pipeline['notes'];

        return [
            'project' => $data['project'],
            'started' => true,
            'stage' => $pipeline['stage'],
            'stageLabel' => $label('stages', $pipeline['stage']),
            'status' => $pipeline['status'],
            'statusLabel' => $label('statuses', $pipeline['status']),
            'round' => $pipeline['round'],
            'devLoops' => $pipeline['devLoops'],
            'notApprovedAt' => $pipeline['droppedAtStage'] === null ? null : $label('stages', $pipeline['droppedAtStage']),
            'intake' => ['answers' => $answers, 'requiredMissing' => $missing, 'complete' => $intake['complete'], 'documentsProvided' => array_map(fn (mixed $c) => $label('documents_provided', $c), (array) $intake['documentsProvided'])],
            'approvers' => ['initialReview' => $names($approvers['initial'] ?? []), 'gutCheck' => $names($approvers['gutcheck'] ?? [])],
            'committee' => $names($pipeline['committee']),
            'currentVote' => $pipeline['tally'] === null ? null : [
                'tally' => $pipeline['tally'],
                'votes' => array_map(fn (array $x) => ['name' => $x['name'], 'vote' => $x['vote'] === null ? 'not yet' : $label('votes', $x['vote'])], $pool),
            ],
            'quadrantVoteOpen' => $pipeline['quadrantsScored'],
            'quadrants' => array_map(fn (array $q) => [
                'quadrant' => $label('quadrants', $q['quadrant']),
                'tally' => $q['tally'],
                'scores' => array_values(array_map(fn (array $s) => ['name' => is_array($s['person'] ?? null) ? $s['person']['name'] : '', 'score' => ($s['score'] ?? null) === null ? null : $label('scores', $s['score']), 'note' => $s['note'] ?? null], array_filter((array) $q['scores'], 'is_array'))),
                'yours' => $q['mine'],
                'documents' => count((array) $q['documents']),
            ], $quadrants),
            'checklist' => [
                'answered' => $checklist['answered'], 'total' => $checklist['total'], 'flags' => $checklist['flags'],
                'flagged' => array_values(array_map(fn (array $i) => $label('checklist', $i['key']), array_filter($items, fn (array $i) => $i['result'] === 'flag'))),
                'unanswered' => array_values(array_map(fn (array $i) => (is_int($i['itemNo']) ? $i['itemNo'] : 0).'. '.$label('checklist', $i['key']), array_filter($items, fn (array $i) => $i['received'] === null || $i['result'] === null))),
            ],
            'notes' => array_map(fn (array $n) => ['author' => is_array($n['author']) ? $n['author']['name'] : '', 'text' => $n['body']], array_slice($notes, -10)),
            'log' => array_map(fn (array $e) => ['stage' => $label('stages', $e['stage']), 'event' => $label('events', $e['event']), 'round' => $e['round'], 'tally' => $e['tally'], 'note' => $e['note'], 'by' => is_array($e['actor']) ? $e['actor']['name'] : null, 'at' => $e['createdAt']], array_slice($log, 0, 20)),
            'youMay' => $can,
        ];
    }
}
