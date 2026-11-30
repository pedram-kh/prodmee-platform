<?php

use App\Domain\Identity\Models\User;
use App\Domain\Sicala\Conversations\SystemPrompt;
use App\Domain\Sicala\Conversations\ToolExecutor;
use App\Domain\Sicala\Provider\FakeProvider;
use App\Domain\Slate\Actions\ManageBudget;
use App\Domain\Slate\Models\BudgetItem;
use App\Domain\Slate\Models\DistributionContact;
use App\Domain\Slate\Models\Pitch;
use App\Domain\Slate\Models\TalentCandidate;
use App\Domain\Slate\Sicala\Tools\AddTalentCandidateTool;
use App\Domain\Tenancy\Models\Company;

use function Pest\Laravel\postJson;

/*
| P2-06 C-S7 (D-C1, D-C2, C6, C8, DC-9, TD-047): Sícala's tools for sales and a project's depth, each
| its route's rules, policy and action; never pitches, buyers, budget or distribution for a partner;
| a talent name Sícala adds is an AI suggestion at Potential; open_page offers a page from a fixed
| list as the stream's link.
*/

/**
 * @param  array<string, mixed>  $input
 * @return array{ok: bool, summary: array<string, string>, error: string, result: array<string, mixed>}
 */
function sdTool(User $user, Company $company, string $tool, array $input, bool $confirm = false): array
{
    return asMemberOf($company, $user, function () use ($user, $company, $tool, $input, $confirm): array {
        $context = toolContext($user, $company);
        $executor = app(ToolExecutor::class);
        $check = $executor->check($tool, $input, $context);
        if (! $check['ok']) {
            return ['ok' => false, 'summary' => [], 'error' => $check['error'], 'result' => []];
        }
        $summary = $check['tool']->summary($check['arguments'], $context);
        $run = $confirm ? $executor->run($check['tool'], $check['arguments'], $context) : ['ok' => true, 'result' => []];

        return ['ok' => $run['ok'], 'summary' => $summary, 'error' => $run['ok'] ? '' : $run['error'], 'result' => $run['ok'] ? $run['result'] : []];
    });
}

test('add_buyer, create_pitch, update_pitch_status: exact cards; the buyer by name; a shared project is not the company\'s to pitch', function () {
    $acme = makeCompany();
    $ana = memberOf($acme, 'member', ['locale' => 'en']);
    $project = makeProject($acme, ['title' => 'Faro', 'people' => [$ana]]);

    expect(sdTool($ana, $acme, 'add_buyer', ['platform' => 'Movistar Plus+', 'territory' => 'Spain'], true))->toMatchArray(['ok' => true, 'summary' => ['platform' => 'Movistar Plus+', 'territory' => 'Spain']])
        ->and(sdTool($ana, $acme, 'add_buyer', ['platform' => 'movistar plus+'])['error'])->toBe('buyer_exists');

    expect(sdTool($ana, $acme, 'create_pitch', ['projectId' => $project->id, 'buyer' => 'MOVISTAR PLUS+', 'nextStep' => 'Send the deck'], true))
        ->toMatchArray(['ok' => true, 'summary' => ['project' => 'Faro', 'buyer' => 'Movistar Plus+', 'status' => 'Preparing', 'nextStep' => 'Send the deck']]);
    expect(sdTool($ana, $acme, 'update_pitch_status', ['projectId' => $project->id, 'buyer' => 'Movistar Plus+', 'status' => 'sent'], true)['summary'])
        ->toBe(['project' => 'Faro', 'buyer' => 'Movistar Plus+', 'status' => 'Preparing → Sent'])
        ->and(inCompany($acme, fn () => Pitch::query()->sole()->status))->toBe('sent')
        ->and(sdTool($ana, $acme, 'create_pitch', ['projectId' => $project->id, 'buyer' => 'Nobody'])['error'])->toBe('buyer_not_found');

    $beta = makeCompany();
    $bea = memberOf($beta, 'owner');
    makePartnership($project, $beta, 'edit');
    makeBuyer($beta, ['platform' => 'HBO']);
    expect(sdTool($bea, $beta, 'create_pitch', ['projectId' => $project->id, 'buyer' => 'HBO'])['error'])->toBe('not_found');
});

test('add_budget_line: the department by name, amounts in the plan\'s currency; never a partner', function () {
    $acme = makeCompany();
    $ana = memberOf($acme, 'owner', ['locale' => 'en']);
    $project = makeProject($acme, ['title' => 'Faro', 'people' => [$ana]]);
    asMemberOf($acme, $ana, fn () => app(ManageBudget::class)->loadStandard($project, $ana->id));
    asMemberOf($acme, $ana, fn () => app(ManageBudget::class)->setCurrency($project, 'EUR', $ana->id));

    expect(sdTool($ana, $acme, 'add_budget_line', ['projectId' => $project->id, 'department' => 'cast', 'label' => 'Lead', 'budgetMinor' => 150050, 'spentMinor' => 20000], true))
        ->toMatchArray(['ok' => true, 'summary' => ['project' => 'Faro', 'department' => 'Cast', 'label' => 'Lead', 'budget' => '€1,500.50', 'spent' => '€200.00']])
        ->and(inCompany($acme, fn () => BudgetItem::query()->sole()->budget_minor))->toBe(150050)
        ->and(sdTool($ana, $acme, 'add_budget_line', ['projectId' => $project->id, 'department' => 'Catering', 'label' => 'X'])['error'])->toBe('department_not_found');

    $beta = makeCompany();
    $bea = memberOf($beta, 'owner');
    makePartnership($project, $beta, 'edit');
    expect(sdTool($bea, $beta, 'add_budget_line', ['projectId' => $project->id, 'department' => 'Cast', 'label' => 'X'])['error'])->toBe('forbidden');
});

test('C8: a name Sícala adds is an AI suggestion at Potential, whatever is asked; a partner with edit adds through S7', function () {
    $acme = makeCompany();
    $ana = memberOf($acme, 'member', ['locale' => 'en']);
    $project = makeProject($acme, ['title' => 'Faro', 'people' => [$ana]]);

    $added = sdTool($ana, $acme, 'add_talent_candidate', ['projectId' => $project->id, 'category' => 'cast', 'name' => 'Ana Torres', 'role' => 'Lead', 'status' => 'attached'], true);
    expect($added['summary'])->toBe(['project' => 'Faro', 'category' => 'Cast', 'name' => 'Ana Torres', 'role' => 'Lead', 'status' => 'Potential · AI suggestion, verify']);
    $row = inCompany($acme, fn () => TalentCandidate::query()->sole());
    expect([$row->source, $row->status])->toBe(['ai', 'potential']);

    expect(sdTool($ana, $acme, 'set_talent_status', ['projectId' => $project->id, 'name' => 'ana torres', 'status' => 'contacted'], true)['summary'])
        ->toBe(['project' => 'Faro', 'name' => 'Ana Torres', 'status' => 'Potential → Contacted'])
        ->and(sdTool($ana, $acme, 'set_talent_status', ['projectId' => $project->id, 'name' => 'Nobody', 'status' => 'contacted'])['error'])->toBe('name_not_found');

    $beta = makeCompany();
    $bea = memberOf($beta, 'owner');
    makePartnership($project, $beta, 'edit');
    sdTool($bea, $beta, 'add_talent_candidate', ['projectId' => $project->id, 'category' => 'director', 'name' => 'Lucía Pérez'], true);
    expect(inCompany($acme, fn () => TalentCandidate::query()->where('name', 'Lucía Pérez')->value('added_as_company_id')))->toBe($beta->id);
});

test('C8: the system prompt says Sícala suggests names only when asked, and suggestions are never a proposal (walk 1, F5)', function () {
    expect(SystemPrompt::TEXT)->toContain('Suggest names for a shortlist (cast, directors, producers) only when the person asks for suggestions')
        ->toContain('Suggestions are names in your answer, never a proposal: propose add_talent_candidate only when the person asks you to add a name.')
        ->and(app(AddTalentCandidateTool::class)->description())
        ->toContain('when they ask for suggestions, give the names in your answer and do not call this tool');
});

test('add_distribution_contact: the owner company only; the card shows the group', function () {
    $acme = makeCompany();
    $ana = memberOf($acme, 'owner', ['locale' => 'en']);
    $project = makeProject($acme, ['title' => 'Faro', 'people' => [$ana]]);

    expect(sdTool($ana, $acme, 'add_distribution_contact', ['projectId' => $project->id, 'name' => 'Ana Torres', 'email' => 'ana@example.com', 'group' => 'cast'], true))
        ->toMatchArray(['ok' => true, 'summary' => ['project' => 'Faro', 'name' => 'Ana Torres', 'email' => 'ana@example.com', 'group' => 'Cast']])
        ->and(inCompany($acme, fn () => DistributionContact::query()->count()))->toBe(1);

    $beta = makeCompany();
    $bea = memberOf($beta, 'owner');
    makePartnership($project, $beta, 'edit');
    expect(sdTool($bea, $beta, 'add_distribution_contact', ['projectId' => $project->id, 'name' => 'X', 'group' => 'crew'])['error'])->toBe('forbidden');
});

test('open_page (CH-007 F6): a project\'s greenlight pipeline is its own page, for the project\'s own company; the section is gone', function () {
    sicalaReady();
    $acme = makeCompany();
    $ana = memberOf($acme, 'owner', ['locale' => 'en']);
    $project = makeProject($acme, ['title' => 'Costa Norte', 'people' => [$ana]]);

    expect(sdTool($ana, $acme, 'open_page', ['page' => 'greenlight-pipeline', 'projectId' => $project->id], true)['result'])
        ->toBe(['route' => 'greenlight-pipeline', 'params' => ['projectId' => $project->id], 'label' => 'Costa Norte · Greenlight'])
        ->and(sdTool($ana, $acme, 'open_page', ['page' => 'greenlight-pipeline'], true)['error'])->toBe('invalid_input:projectId')
        ->and(sdTool($ana, $acme, 'open_page', ['page' => 'project', 'projectId' => $project->id, 'section' => 'greenlight'], true)['error'])->toBe('invalid_input:section');
    $ext = memberOf($acme, 'external');
    onProject($project, $ext);
    expect(sdTool($ext, $acme, 'open_page', ['page' => 'greenlight-pipeline', 'projectId' => $project->id], true)['error'])->toBe('forbidden');
});

test('open_page: a page from the fixed list as the stream\'s link; an unseen project or a section the audience does not see is refused', function () {
    sicalaReady();
    $acme = makeCompany();
    $ana = memberOf($acme, 'owner', ['locale' => 'en']);
    $project = makeProject($acme, ['title' => 'Costa Norte', 'people' => [$ana]]);
    $h = actingInCompany($ana, $acme);

    $out = sdTool($ana, $acme, 'open_page', ['page' => 'project', 'projectId' => $project->id, 'section' => 'budget'], true);
    expect($out['result'])->toBe(['route' => 'project', 'params' => ['projectId' => $project->id, 'section' => 'budget'], 'label' => 'Costa Norte · Budget'])
        ->and(sdTool($ana, $acme, 'open_page', ['page' => 'sales'], true)['result'])->toBe(['route' => 'sales', 'params' => [], 'label' => 'Sales'])
        ->and(sdTool($ana, $acme, 'open_page', ['page' => 'https://evil.test'])['error'])->toBe('invalid_input:page')
        ->and(sdTool($ana, $acme, 'open_page', ['page' => 'project', 'projectId' => makeProject(makeCompany())->id], true)['error'])->toBe('not_found');
    $ext = memberOf($acme, 'external');
    onProject($project, $ext);
    expect(sdTool($ext, $acme, 'open_page', ['page' => 'project', 'projectId' => $project->id, 'section' => 'budget'], true)['error'])->toBe('forbidden');

    // Through the stream: tool.status carries the link.
    $id = sicalaConversation($h, '/api/v1/company/sicala');
    app(FakeProvider::class)->queue(
        ['blocks' => [['tool' => 'open_page', 'input' => ['page' => 'project', 'projectId' => $project->id, 'section' => 'budget']]]],
        ['blocks' => [['text' => 'Here it is.']]],
    );
    $stream = postJson("/api/v1/company/sicala/conversations/{$id}/messages", ['text' => 'Open the budget'], $h)->assertOk();
    expect(sseEvent($stream, 'tool.status')['link'] ?? null)->toBe(['route' => 'project', 'params' => ['projectId' => $project->id, 'section' => 'budget'], 'label' => 'Costa Norte · Budget']);
});
