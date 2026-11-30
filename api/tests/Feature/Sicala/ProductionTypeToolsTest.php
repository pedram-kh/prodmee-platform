<?php

use App\Domain\Identity\Models\User;
use App\Domain\Sicala\Services\Tool;
use App\Domain\Slate\Sicala\Tools\GetProject;
use App\Domain\Slate\Sicala\Tools\SearchProjects;
use App\Domain\Slate\Sicala\Tools\UpdateProjectTool;
use App\Domain\Tenancy\Models\Company;

/*
| CH-009 F11g: Sícala's get_project and search_projects return the production type (its label) and
| search filters by it; create_project and update_project accept it under the form's rules: a
| partner with edit may not change it. An external's answers leave it out (F11f).
*/

/**
 * @param  class-string<Tool>  $tool
 * @param  array<string, mixed>  $arguments
 */
function typeTool(string $tool, User $user, Company $company, array $arguments, string $method = 'run'): mixed
{
    return asMemberOf($company, $user, function () use ($tool, $user, $company, $arguments, $method) {
        $instance = app($tool);
        assert($instance instanceof Tool);

        return $instance->{$method}($arguments, toolContext($user, $company));
    });
}

test('get_project and search_projects return the type as a label; search filters by it', function () {
    $company = makeCompany();
    $owner = memberOf($company, 'owner');
    $service = makeProject($company, ['title' => 'For hire', 'production_type' => 'service']);
    makeProject($company, ['title' => 'Own']);

    $read = typeTool(GetProject::class, $owner, $company, ['projectId' => $service->id]);
    expect(data_get($read, 'project.productionType'))->toBe('Service');

    $found = typeTool(SearchProjects::class, $owner, $company, ['productionType' => 'service']);
    expect(data_get($found, 'projects.*.title'))->toBe(['For hire'])
        ->and(data_get($found, 'projects.0.productionType'))->toBe('Service');
});

test('an external\'s answers leave the type out', function () {
    $company = makeCompany();
    $external = memberOf($company, 'external');
    $project = makeProject($company, ['title' => 'Shared', 'production_type' => 'service', 'people' => [$external]]);

    $read = typeTool(GetProject::class, $external, $company, ['projectId' => $project->id]);
    $found = typeTool(SearchProjects::class, $external, $company, []);
    expect(data_get($read, 'project'))->not->toHaveKey('productionType')
        ->and(data_get($found, 'projects.0'))->not->toHaveKey('productionType');
});

test('update_project: an owner may propose it; a partner with edit is refused the field', function () {
    $acme = makeCompany();
    $beta = makeCompany();
    $owner = memberOf($acme, 'owner');
    $bea = memberOf($beta, 'owner');
    $project = makeProject($acme, ['title' => 'Border']);
    makePartnership($project, $beta, 'edit');

    expect(typeTool(UpdateProjectTool::class, $owner, $acme, ['projectId' => $project->id, 'productionType' => 'service'], 'authorize'))->toBeNull();
    expect(typeTool(UpdateProjectTool::class, $bea, $beta, ['projectId' => $project->id, 'productionType' => 'service'], 'authorize'))->toBe('forbidden_field');
    expect(typeTool(UpdateProjectTool::class, $bea, $beta, ['projectId' => $project->id, 'title' => 'X'], 'authorize'))->toBeNull();
});
