<?php

use App\Domain\Identity\Models\User;
use App\Domain\Tenancy\Models\Company;

use function Pest\Laravel\getJson;

/*
| P3 walk F7: the board's and the list's project cards carry the greenlight status and stage for the
| project's own company only; an external, a partner and the client pages get nothing (each its own
| allowlist; a client page uses PublicProjectResource, which has no such field).
*/

/** @return array<string, mixed> the card of this project in the person's /projects answer */
function cardOf(string $projectId, User $user, Company $company): array
{
    foreach (jsonRows(getJson('/api/v1/projects', actingInCompany($user, $company))->assertOk(), 'data') as $card) {
        if ($card['id'] === $projectId) {
            return $card;
        }
    }
    throw new RuntimeException('card not found');
}

test('internal people see the greenlight status and stage on the card; no pipeline: null', function () {
    $company = makeCompany();
    $owner = memberOf($company, 'owner');
    $member = memberOf($company);
    $with = makeProject($company, ['people' => [$member]]);
    $without = makeProject($company, ['people' => [$member]]);
    pipelineAt($with, 'gutcheck', 'passed');

    expect(cardOf($with->id, $owner, $company)['greenlight'])->toBe(['status' => 'passed', 'stage' => 'gutcheck'])
        ->and(cardOf($with->id, $member, $company)['greenlight'])->toBe(['status' => 'passed', 'stage' => 'gutcheck'])
        ->and(cardOf($without->id, $owner, $company)['greenlight'])->toBeNull();
});

test('an external on the project, and a partner, get no greenlight on the card', function () {
    $company = makeCompany();
    $external = memberOf($company, 'external');
    $project = makeProject($company, ['people' => [$external]]);
    pipelineAt($project, 'committee', 'greenlit');
    $partner = makeCompany();
    $partnerOwner = memberOf($partner, 'owner');
    makePartnership($project, $partner, 'edit', people: [$partnerOwner]);

    expect(cardOf($project->id, $external, $company)['greenlight'])->toBeNull()
        ->and(cardOf($project->id, $partnerOwner, $partner)['greenlight'])->toBeNull();
});

test('a client page has no greenlight field', function () {
    expect(file_get_contents(base_path('app/Domain/Slate/Http/Resources/PublicProjectResource.php')))->not->toContain('greenlight');
});
