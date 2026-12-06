<?php

namespace App\Domain\Greenlight\Services;

use App\Domain\Greenlight\Actions\Voting;
use App\Domain\Greenlight\Models\CommitteeMember;
use App\Domain\Greenlight\Models\Greenlight;
use App\Domain\Greenlight\Models\GreenlightApprover;
use App\Domain\Greenlight\Models\GreenlightChecklistItem;
use App\Domain\Greenlight\Models\GreenlightEvent;
use App\Domain\Greenlight\Models\GreenlightIntake;
use App\Domain\Greenlight\Models\GreenlightNote;
use App\Domain\Greenlight\Models\GreenlightQuadrantDocument;
use App\Domain\Greenlight\Models\GreenlightQuadrantScore;
use App\Domain\Greenlight\Models\GreenlightVote;
use App\Domain\Slate\Services\GreenlightProjects;
use App\Domain\Tenancy\Services\Companies;
use App\Support\Tenancy\CurrentCompany;

/**
 * A pipeline as the API shows it (P3; C1): the project's allowlisted fields only (title, format,
 * genre; the intake's pre-fill for those who edit it), and everything of the pipeline. Votes and notes
 * are shown by name to everyone who views it (the prototype, L6543–L6548). Names are read now.
 */
final class PipelineView
{
    public function __construct(
        private readonly Pools $pools,
        private readonly People $people,
        private readonly Voting $voting,
        private readonly GreenlightProjects $projects,
        private readonly Companies $companies,
        private readonly CurrentCompany $current,
    ) {}

    /** @return array<string, mixed> */
    public function of(Pipeline $p): array
    {
        $project = [
            'id' => $p->project->id,
            'title' => $p->project->title,
            'format' => $p->project->format,
            'genre' => $p->project->genre,
            'archived' => $p->project->archived,
        ];
        $gl = $p->greenlight;
        $can = [
            'start' => GreenlightAccess::canStart($p),
            'run' => GreenlightAccess::canRun($p),
            'decide' => GreenlightAccess::canDecide($p),
            'score' => GreenlightAccess::canScore($p),
            'vote' => false,
            'cancel' => false,
            'openProject' => $p->insider,
        ];
        if ($gl === null) {
            return ['project' => $project, 'pipeline' => null, 'can' => $can];
        }

        $committee = $this->pools->committee();
        $approvers = ['initial' => $this->pools->approvers($gl, 'initial'), 'gutcheck' => $this->pools->approvers($gl, 'gutcheck')];
        $pool = Pools::isVotingStage($gl->stage) ? ($approvers[$gl->stage] ?? $committee) : [];
        // CH-011 X8b: an owner or admin may cancel it while it is untouched at Submission.
        $can['cancel'] = $can['run'] && $p->manager && Untouched::check($gl);
        $can['vote'] = $can['run'] || $p->participant ? ($gl->status === 'open' && in_array($p->userId, $pool, true) && ! $p->project->archived) : false;

        /** @var list<string> $seated */
        $seated = CommitteeMember::query()->orderBy('created_at')->orderBy('id')->pluck('user_id')->all();
        $votes = GreenlightVote::query()->where('greenlight_id', $gl->id)->orderBy('stage')->orderBy('round')->orderBy('created_at')->get();
        $notes = GreenlightNote::query()->where('greenlight_id', $gl->id)->orderBy('created_at')->orderBy('id')->get();
        $log = GreenlightEvent::query()->where('greenlight_id', $gl->id)->orderByDesc('created_at')->orderByDesc('id')->get();
        $named = GreenlightApprover::query()->where('greenlight_id', $gl->id)->orderBy('created_at')->orderBy('id')->get();
        $ids = [
            ...$seated, ...$named->pluck('user_id')->all(), ...$votes->pluck('user_id')->all(),
            ...$notes->pluck('author_id')->all(), ...$log->pluck('actor_id')->all(), $gl->manager_id,
        ];
        $names = $this->people->names(array_values(array_filter($ids, 'is_string')));
        $person = fn (?string $id, array $counting = []) => [
            'id' => $id,
            'name' => $id === null ? __('greenlight.deleted_user') : ($names[$id] ?? __('greenlight.deleted_user')),
            'counts' => $id !== null && in_array($id, $counting, true),
        ];

        $tally = Pools::isVotingStage($gl->stage) ? $this->voting->tally($gl, $gl->stage, $gl->round, $pool) : null;
        $current = $votes->where('stage', $gl->stage)->where('round', $gl->round)->pluck('value', 'user_id')->all();

        return [
            'project' => $project,
            'pipeline' => [
                'id' => $gl->id,
                'stage' => $gl->stage,
                'status' => $gl->status,
                'round' => $gl->round,
                'devLoops' => $gl->dev_loops,
                'droppedAtStage' => $gl->dropped_at_stage,
                'submittedAt' => $gl->submitted_at?->toIso8601ZuluString(),
                'sentAt' => $gl->sent_at?->toIso8601ZuluString(),
                'decidedAt' => $gl->decided_at?->toIso8601ZuluString(),
                'manager' => $gl->manager_id === null ? null : $person($gl->manager_id, [$gl->manager_id]),
                'intake' => $this->intake($gl, $can['run']),
                'approvers' => [
                    'initial' => array_values($named->where('stage', 'initial')->map(fn (GreenlightApprover $a) => $person($a->user_id, $approvers['initial']))->all()),
                    'gutcheck' => array_values($named->where('stage', 'gutcheck')->map(fn (GreenlightApprover $a) => $person($a->user_id, $approvers['gutcheck']))->all()),
                ],
                'committee' => array_map(fn (string $id) => $person($id, $committee), $seated),
                'pool' => array_map(fn (string $id) => $person($id, $pool) + ['vote' => $current[$id] ?? null], $pool),
                'tally' => $tally === null ? null : ['yes' => $tally['yes'], 'no' => $tally['no'], 'abstain' => $tally['abstain'], 'pool' => $tally['pool']],
                'votes' => array_values($votes->map(fn (GreenlightVote $v) => [
                    'stage' => $v->stage,
                    'round' => $v->round,
                    'person' => $person($v->user_id, $v->stage === $gl->stage && $v->round === $gl->round ? $pool : ($approvers[$v->stage] ?? $committee)),
                    'value' => $v->value,
                ])->all()),
                'quadrants' => $this->quadrants($gl, $p->userId),
                'quadrantsScored' => Voting::quadrantsScored($gl, $this->pools),
                'checklist' => $this->checklist($gl),
                'notes' => array_values($notes->map(fn (GreenlightNote $n) => [
                    'id' => $n->id,
                    'author' => $person($n->author_id, array_filter([$n->author_id], 'is_string')),
                    'body' => $n->body,
                    'createdAt' => $n->created_at->toIso8601ZuluString(),
                    'editedAt' => $n->edited_at?->toIso8601ZuluString(),
                    'can' => [
                        'edit' => $can['run'] && $n->author_id === $p->userId,
                        'delete' => $can['run'] && ($n->author_id === $p->userId || $p->manager),
                    ],
                ])->all()),
                'log' => array_values($log->map(fn (GreenlightEvent $e) => [
                    'id' => $e->id,
                    'stage' => $e->stage,
                    'round' => $e->round,
                    'event' => $e->event,
                    'tally' => $e->tally,
                    'note' => $e->note,
                    'actor' => $e->actor_id === null ? null : $person($e->actor_id, [$e->actor_id]),
                    'createdAt' => $e->created_at->toIso8601ZuluString(),
                ])->all()),
                'candidates' => $can['run'] ? $this->people->candidates([]) : [],
            ],
            'can' => $can,
        ];
    }

    /** @return array<string, mixed> */
    private function intake(Greenlight $gl, bool $edits): array
    {
        $intake = GreenlightIntake::query()->where('greenlight_id', $gl->id)->first();
        $fields = $intake === null ? [] : $intake->fields;

        return [
            'fields' => (object) $fields,
            'documentsProvided' => $intake === null ? [] : $intake->documents_provided,
            'done' => Intake::done($fields),
            'required' => count(Intake::required()),
            'complete' => Intake::complete($fields),
            'completedAt' => $intake?->completed_at?->toIso8601ZuluString(),
            // L6082–L6084: the project's genre, logline (or tagline) and the company's name, offered to
            // whoever edits an empty form; saved only when they save.
            'prefill' => $edits ? [
                'genre' => $this->projectGenre($gl),
                'logline' => $this->projectLogline($gl),
                'prodco' => $this->companies->names([$this->current->require()])[$this->current->require()] ?? null,
            ] : null,
        ];
    }

    /**
     * P3 walk D3: each quadrant with every person's own score and note (by name; `counts` false for
     * someone who no longer counts), the tally among those who count, the person's own, and the
     * documents.
     *
     * @return list<array<string, mixed>>
     */
    private function quadrants(Greenlight $gl, string $userId): array
    {
        $rows = GreenlightQuadrantScore::query()->where('greenlight_id', $gl->id)->orderBy('created_at')->orderBy('id')->get();
        $people = array_values(array_unique(array_filter(array_map(fn (GreenlightQuadrantScore $r) => $r->user_id, $rows->all()), 'is_string')));
        $names = $this->people->names($people);
        $counting = $this->pools->counting($people);
        $links = GreenlightQuadrantDocument::query()->where('greenlight_id', $gl->id)->orderBy('created_at')->orderBy('id')->get();
        $documents = $this->projects->documents($gl->project_id, array_values(array_map(fn (GreenlightQuadrantDocument $l) => $l->project_document_id, $links->all())));
        $list = [];
        foreach (Rules::quadrants() as $q) {
            $scores = array_values(array_filter($rows->all(), fn (GreenlightQuadrantScore $r) => $r->quadrant === $q));
            $tally = ['strong' => 0, 'ok' => 0, 'weak' => 0];
            foreach ($scores as $r) {
                if ($r->score !== null && in_array($r->user_id, $counting, true)) {
                    $tally[$r->score]++;
                }
            }
            $mine = array_values(array_filter($scores, fn (GreenlightQuadrantScore $r) => $r->user_id === $userId))[0] ?? null;
            $list[] = [
                'quadrant' => $q,
                'scores' => array_map(fn (GreenlightQuadrantScore $r) => [
                    'person' => [
                        'id' => $r->user_id,
                        'name' => $r->user_id === null ? __('greenlight.deleted_user') : ($names[$r->user_id] ?? __('greenlight.deleted_user')),
                        'counts' => in_array($r->user_id, $counting, true),
                    ],
                    'score' => $r->score,
                    'note' => $r->note,
                    'updatedAt' => $r->updated_at->toIso8601ZuluString(),
                ], $scores),
                'tally' => $tally,
                'mine' => ['score' => $mine?->score, 'note' => $mine?->note],
                'documents' => array_values(array_filter(array_map(function (GreenlightQuadrantDocument $l) use ($documents): ?array {
                    $doc = $documents[$l->project_document_id] ?? null;

                    return $doc === null ? null : [
                        'id' => $l->project_document_id,
                        'name' => $doc['file']->originalName,
                        'mimeType' => $doc['file']->mimeType,
                        'sizeBytes' => $doc['file']->sizeBytes,
                        'ready' => $doc['file']->status === 'ready',
                    ];
                }, $links->where('quadrant', $q)->values()->all()))),
            ];
        }

        return $list;
    }

    /** @return array<string, mixed> */
    private function checklist(Greenlight $gl): array
    {
        $rows = GreenlightChecklistItem::query()->where('greenlight_id', $gl->id)->get()->keyBy('item_no');
        $items = [];
        $answered = 0;
        $flags = 0;
        foreach (Rules::checklist() as $i => $key) {
            $row = $rows->get($i + 1);
            $answered += $row !== null && $row->received !== null && $row->result !== null ? 1 : 0;
            $flags += $row?->result === 'flag' ? 1 : 0;
            $items[] = ['itemNo' => $i + 1, 'key' => $key, 'received' => $row?->received, 'result' => $row?->result, 'note' => $row?->note];
        }

        return ['answered' => $answered, 'flags' => $flags, 'total' => count($items), 'complete' => $answered === count($items), 'items' => $items];
    }

    private function projectGenre(Greenlight $gl): ?string
    {
        return $this->projects->facts($gl->project_id)?->genreText;
    }

    private function projectLogline(Greenlight $gl): ?string
    {
        $facts = $this->projects->facts($gl->project_id);

        return $facts === null ? null : ($facts->logline ?? $facts->tagline);
    }
}
