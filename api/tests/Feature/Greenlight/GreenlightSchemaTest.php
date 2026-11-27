<?php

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
use App\Domain\Slate\Services\ProjectAccess;
use App\Support\Tenancy\NoCurrentCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/*
| What the database itself enforces for the greenlight tables (P3, A1; P3-plan.md "Data model").
| Each rule is tested with raw SQL, so it holds even if an action's own check were removed.
*/

/** A raw pipeline row; returns its id. */
function rawGreenlight(string $companyId, string $projectId, string $stage = 'submission', string $status = 'open', ?string $dropped = null): string
{
    $id = (string) Str::uuid7();
    DB::insert('insert into greenlights (id, company_id, project_id, stage, status, dropped_at_stage, created_at, updated_at) values (?, ?, ?, ?, ?, ?, now(), now())', [$id, $companyId, $projectId, $stage, $status, $dropped]);

    return $id;
}

/** @return list<string> */
function constraintCodes(string $name): array
{
    $definition = textOf(DB::scalar('select pg_get_constraintdef(oid) from pg_constraint where conname = ?', [$name]));
    preg_match_all("/'([a-z0-9_]+)'::/", $definition, $matches);

    return $matches[1];
}

test('the lists in the check constraints equal config/prodmee/greenlight.php', function () {
    expect(constraintCodes('greenlights_stage_check'))->toBe(config('prodmee.greenlight.stages'))
        ->and(constraintCodes('greenlights_status_check'))->toBe(config('prodmee.greenlight.statuses'))
        ->and(constraintCodes('greenlight_approvers_stage_check'))->toBe(config('prodmee.greenlight.approver_stages'))
        ->and(constraintCodes('greenlight_votes_stage_check'))->toBe(['initial', 'gutcheck', 'quadrant', 'committee'])
        ->and(constraintCodes('greenlight_votes_value_check'))->toBe(config('prodmee.greenlight.votes'))
        ->and(constraintCodes('greenlight_quadrant_scores_quadrant_check'))->toBe(config('prodmee.greenlight.quadrants'))
        ->and(constraintCodes('greenlight_quadrant_documents_quadrant_check'))->toBe(config('prodmee.greenlight.quadrants'))
        ->and(constraintCodes('greenlight_quadrant_scores_score_check'))->toBe(config('prodmee.greenlight.scores'))
        ->and(constraintCodes('greenlight_checklist_received_check'))->toBe(config('prodmee.greenlight.received'))
        ->and(constraintCodes('greenlight_checklist_result_check'))->toBe(config('prodmee.greenlight.results'))
        ->and(constraintCodes('greenlight_events_event_check'))->toBe(config('prodmee.greenlight.events'))
        ->and(constraintCodes('greenlight_events_stage_check'))->toBe(config('prodmee.greenlight.stages'))
        ->and(config('prodmee.greenlight.checklist'))->toHaveCount(22)
        ->and(config('prodmee.greenlight.documents_provided'))->toHaveCount(17)
        ->and(config('prodmee.greenlight.intake.required'))->toBe(['producers', 'director', 'writers', 'prodco', 'genre', 'budget']);
    /** @var list<string> $approverStages */
    $approverStages = config('prodmee.greenlight.approver_stages');
    /** @var list<string> $committeeStages */
    $committeeStages = config('prodmee.greenlight.committee_stages');
    /** @var list<string> $required */
    $required = config('prodmee.greenlight.intake.required');
    expect([...$approverStages, ...$committeeStages])->toBe(['initial', 'gutcheck', 'quadrant', 'committee']);
    /** @var list<string> $business */
    $business = config('prodmee.greenlight.intake.business');
    /** @var list<string> $finance */
    $finance = config('prodmee.greenlight.intake.finance');
    expect(array_diff($required, [...$business, ...$finance]))->toBe([]);
});

test('one pipeline per project, and only a project of its own company', function () {
    $a = makeCompany();
    $b = makeCompany();
    $projectOfA = makeProject($a);

    expect(sqlState('insert into greenlights (id, company_id, project_id, created_at, updated_at) values (?, ?, ?, now(), now())', [(string) Str::uuid7(), $b->id, $projectOfA->id]))->toBe('23503');
    rawGreenlight($a->id, $projectOfA->id);
    expect(sqlState('insert into greenlights (id, company_id, project_id, created_at, updated_at) values (?, ?, ?, now(), now())', [(string) Str::uuid7(), $a->id, $projectOfA->id]))->toBe('23505');
});

test('passed names its stage, and only then; greenlit only at the committee', function () {
    $company = makeCompany();
    $insert = fn (string $stage, string $status, ?string $dropped) => sqlState(
        'insert into greenlights (id, company_id, project_id, stage, status, dropped_at_stage, created_at, updated_at) values (?, ?, ?, ?, ?, ?, now(), now())',
        [(string) Str::uuid7(), $company->id, makeProject($company)->id, $stage, $status, $dropped],
    );

    expect($insert('initial', 'passed', null))->toBe('23514')
        ->and($insert('initial', 'open', 'initial'))->toBe('23514')
        ->and($insert('gutcheck', 'passed', 'initial'))->toBe('23514')
        ->and($insert('ready', 'passed', 'ready'))->toBe('23514')
        ->and($insert('quadrant', 'greenlit', null))->toBe('23514')
        ->and($insert('committee', 'committee', null))->toBe('23514')
        ->and($insert('gutcheck', 'passed', 'gutcheck'))->toBe('ok')
        ->and($insert('committee', 'greenlit', null))->toBe('ok');
});

test('a child row of a pipeline refuses another company', function () {
    $a = makeCompany();
    $b = makeCompany();
    $gl = rawGreenlight($a->id, makeProject($a)->id);
    $now = 'now(), now()';

    expect(sqlState("insert into greenlight_intake (id, company_id, greenlight_id, created_at, updated_at) values (?, ?, ?, $now)", [(string) Str::uuid7(), $b->id, $gl]))->toBe('23503')
        ->and(sqlState("insert into greenlight_votes (id, company_id, greenlight_id, stage, round, value, created_at, updated_at) values (?, ?, ?, 'initial', 1, 'yes', $now)", [(string) Str::uuid7(), $b->id, $gl]))->toBe('23503')
        ->and(sqlState("insert into greenlight_quadrant_scores (id, company_id, greenlight_id, quadrant, created_at, updated_at) values (?, ?, ?, 'creative', $now)", [(string) Str::uuid7(), $b->id, $gl]))->toBe('23503')
        ->and(sqlState("insert into greenlight_checklist (id, company_id, greenlight_id, item_no, created_at, updated_at) values (?, ?, ?, 1, $now)", [(string) Str::uuid7(), $b->id, $gl]))->toBe('23503')
        ->and(sqlState("insert into greenlight_notes (id, company_id, greenlight_id, body, created_at, updated_at) values (?, ?, ?, 'x', $now)", [(string) Str::uuid7(), $b->id, $gl]))->toBe('23503')
        ->and(sqlState("insert into greenlight_events (id, company_id, greenlight_id, stage, round, event, created_at) values (?, ?, ?, 'initial', 1, 'approved', now())", [(string) Str::uuid7(), $b->id, $gl]))->toBe('23503');
});

test('a committee seat and an approver must be members of the company', function () {
    $a = makeCompany();
    $b = makeCompany();
    $memberOfA = memberOf($a);
    $memberOfB = memberOf($b);
    $gl = rawGreenlight($a->id, makeProject($a)->id);

    expect(sqlState('insert into greenlight_committee_members (id, company_id, user_id, created_at) values (?, ?, ?, now())', [(string) Str::uuid7(), $a->id, $memberOfB->id]))->toBe('23503')
        ->and(sqlState("insert into greenlight_approvers (id, company_id, greenlight_id, stage, user_id, created_at, updated_at) values (?, ?, ?, 'initial', ?, now(), now())", [(string) Str::uuid7(), $a->id, $gl, $memberOfB->id]))->toBe('23503')
        ->and(sqlState("insert into greenlight_approvers (id, company_id, greenlight_id, stage, user_id, created_at, updated_at) values (?, ?, ?, 'quadrant', ?, now(), now())", [(string) Str::uuid7(), $a->id, $gl, $memberOfA->id]))->toBe('23514')
        ->and(sqlState('insert into greenlight_committee_members (id, company_id, user_id, created_at) values (?, ?, ?, now())', [(string) Str::uuid7(), $a->id, $memberOfA->id]))->toBe('ok')
        ->and(sqlState('insert into greenlight_committee_members (id, company_id, user_id, created_at) values (?, ?, ?, now())', [(string) Str::uuid7(), $a->id, $memberOfA->id]))->toBe('23505');
});

test('one vote per person, stage and round; a value is yes, no or abstain', function () {
    $company = makeCompany();
    $voter = memberOf($company);
    $gl = rawGreenlight($company->id, makeProject($company)->id);
    $vote = fn (string $stage, int $round, string $value) => sqlState(
        'insert into greenlight_votes (id, company_id, greenlight_id, stage, round, user_id, value, created_at, updated_at) values (?, ?, ?, ?, ?, ?, ?, now(), now())',
        [(string) Str::uuid7(), $company->id, $gl, $stage, $round, $voter->id, $value],
    );

    expect($vote('initial', 1, 'yes'))->toBe('ok')
        ->and($vote('initial', 1, 'no'))->toBe('23505')
        ->and($vote('initial', 2, 'no'))->toBe('ok')
        ->and($vote('ready', 1, 'yes'))->toBe('23514')
        ->and($vote('gutcheck', 1, 'maybe'))->toBe('23514')
        ->and($vote('gutcheck', 0, 'yes'))->toBe('23514');
});

test('the check-list has items 1 to 22 only, once each', function () {
    $company = makeCompany();
    $gl = rawGreenlight($company->id, makeProject($company)->id);
    $item = fn (int $no, ?string $received = null) => sqlState(
        'insert into greenlight_checklist (id, company_id, greenlight_id, item_no, received, created_at, updated_at) values (?, ?, ?, ?, ?, now(), now())',
        [(string) Str::uuid7(), $company->id, $gl, $no, $received],
    );

    expect($item(0))->toBe('23514')
        ->and($item(23))->toBe('23514')
        ->and($item(22, 'nah'))->toBe('23514')
        ->and($item(22, 'na'))->toBe('ok')
        ->and($item(22))->toBe('23505');
});

test('a quadrant document is a document of the same company', function () {
    $a = makeCompany();
    $b = makeCompany();
    $gl = rawGreenlight($a->id, makeProject($a)->id);

    expect(sqlState("insert into greenlight_quadrant_documents (id, company_id, greenlight_id, quadrant, project_document_id, created_at, updated_at) values (?, ?, ?, 'creative', ?, now(), now())", [(string) Str::uuid7(), $a->id, $gl, (string) Str::uuid7()]))->toBe('23503')
        ->and(sqlState("insert into greenlight_quadrant_documents (id, company_id, greenlight_id, quadrant, project_document_id, created_at, updated_at) values (?, ?, ?, 'creative', ?, now(), now())", [(string) Str::uuid7(), $b->id, $gl, (string) Str::uuid7()]))->toBe('23503');
});

test('the decision log is append-only: no update, no delete; only an erased actor becomes null', function () {
    $company = makeCompany();
    $actor = memberOf($company);
    $gl = rawGreenlight($company->id, makeProject($company)->id);
    $id = (string) Str::uuid7();
    DB::insert("insert into greenlight_events (id, company_id, greenlight_id, stage, round, event, actor_id, created_at) values (?, ?, ?, 'initial', 1, 'approved', ?, now())", [$id, $company->id, $gl, $actor->id]);

    expect(sqlState("update greenlight_events set event = 'rejected' where id = ?", [$id]))->toBe('42501')
        ->and(sqlState('delete from greenlight_events where id = ?', [$id]))->toBe('42501')
        ->and(sqlState('update greenlight_events set actor_id = null, note = ? where id = ?', ['x', $id]))->toBe('42501')
        ->and(sqlState('update greenlight_events set actor_id = null where id = ?', [$id]))->toBe('ok');
});

test('every greenlight model fails closed without a current company', function (string $model) {
    /** @var class-string<Model> $model */
    expect(fn () => $model::query()->count())->toThrow(NoCurrentCompany::class);
})->with([
    CommitteeMember::class, Greenlight::class, GreenlightIntake::class, GreenlightApprover::class, GreenlightVote::class,
    GreenlightQuadrantScore::class, GreenlightQuadrantDocument::class, GreenlightChecklistItem::class, GreenlightNote::class, GreenlightEvent::class,
]);

test('P6 = A: the greenlight document collection is internal only', function () {
    expect(constraintCodes('project_documents_collection_check'))->toContain('greenlight')
        ->and(ProjectAccess::seesDocuments('internal', 'greenlight'))->toBeTrue()
        ->and(ProjectAccess::seesDocuments('partner_edit', 'greenlight'))->toBeFalse()
        ->and(ProjectAccess::seesDocuments('partner_read', 'greenlight'))->toBeFalse()
        ->and(ProjectAccess::seesDocuments('external', 'greenlight'))->toBeFalse()
        ->and(ProjectAccess::seesDocuments('client', 'greenlight'))->toBeFalse()
        ->and(ProjectAccess::documentCollections('internal'))->not->toContain('greenlight');
});

test('P3 walk D1: one score per person, quadrant and pipeline; the old shared table is gone', function () {
    $company = makeCompany();
    $a = memberOf($company);
    $gl = rawGreenlight($company->id, makeProject($company)->id);
    $score = fn (string $userId, string $q, ?string $value) => sqlState(
        'insert into greenlight_quadrant_scores (id, company_id, greenlight_id, quadrant, user_id, score, created_at, updated_at) values (?, ?, ?, ?, ?, ?, now(), now())',
        [(string) Str::uuid7(), $company->id, $gl, $q, $userId, $value],
    );

    expect($score($a->id, 'creative', 'strong'))->toBe('ok')
        ->and($score($a->id, 'creative', 'weak'))->toBe('23505')
        ->and($score($a->id, 'finance', null))->toBe('ok')
        ->and($score($a->id, 'legal', 'ok'))->toBe('23514')
        ->and($score($a->id, 'production', 'great'))->toBe('23514')
        ->and(Schema::hasTable('greenlight_quadrants'))->toBeFalse();
});
