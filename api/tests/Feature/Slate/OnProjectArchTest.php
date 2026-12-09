<?php

/*
| CH-008, condition C4: one helper defines "on the project". No file in app/ reads `project_members`
| or `project_groups` (by table name or by model) except the helper itself, the models, and the
| writes listed below, each with its reason. A new reader of either table fails here until it uses
| OnProject or is added to this list with a reason.
*/

const ON_PROJECT_ALLOWED = [
    // The one definition (C4).
    'app/Domain/Slate/Services/OnProject.php' => 'the helper',
    'app/Domain/Slate/Models/ProjectMember.php' => 'the model',
    'app/Domain/Slate/Models/ProjectGroup.php' => 'the model',
    // Writes: they create or delete the rows; whether a row exists is the write's own question
    // (already on? nothing to remove?), never whether someone may see a project.
    'app/Domain/Slate/Actions/ManageProjectPeople.php' => 'adds and removes people',
    'app/Domain/Slate/Actions/ManageProjectGroups.php' => 'adds and removes groups',
    'app/Domain/Slate/Actions/CreateProject.php' => 'puts the creator on the new project',
    'app/Domain/Slate/Sicala/Tools/AddProjectPeopleTool.php' => 'skips people already on (a write)',
    'app/Domain/Slate/Sicala/Tools/RemoveProjectPersonTool.php' => 'refuses to remove someone not on it (a write)',
    'app/Console/Commands/StagingSeedCommand.php' => 'staging only: seeds people on projects',
    'app/Console/Legacy/LegacyImporter.php' => 'LEGACY-01: writes the old project_user rows (skips one already written)',
    // P4 run 2: setter S10's guard names the tables a writer's deal may write (CreateProject::fromDeal
    // puts the one person on); it reads neither table.
    'app/Support/Tenancy/CurrentCompany.php' => 'S10 guard: the table list of a deal\'s writes',
];

/** @return array<string, string> path => source, every PHP file under app/ */
function onProjectSources(): array
{
    $root = dirname(__DIR__, 3);
    $files = [];
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root.'/app'));
    foreach ($it as $file) {
        if ($file instanceof SplFileInfo && $file->getExtension() === 'php') {
            $path = substr($file->getPathname(), strlen($root) + 1);
            $files[$path] = (string) file_get_contents($file->getPathname());
        }
    }
    ksort($files);

    return $files;
}

test('only OnProject (and the listed writes) read project_members or project_groups (C4)', function () {
    // The table names as words (not partner_project_members) and the models (not PartnerProjectMember).
    $pattern = '/(?<![a-z_])(project_members|project_groups)(?![a-z_])|(?<![A-Za-z\\\\])(ProjectMember|ProjectGroup)::/';
    $offenders = [];
    foreach (onProjectSources() as $path => $source) {
        if (preg_match($pattern, $source) === 1 && ! array_key_exists($path, ON_PROJECT_ALLOWED)) {
            $offenders[] = $path;
        }
    }

    expect($offenders)->toBe([]);
});

test('the list names only files that exist and still read the tables (no stale entries)', function () {
    $sources = onProjectSources();
    $pattern = '/(?<![a-z_])(project_members|project_groups)(?![a-z_])|(?<![A-Za-z\\\\])(ProjectMember|ProjectGroup)\b/';
    foreach (array_keys(ON_PROJECT_ALLOWED) as $path) {
        expect($sources)->toHaveKey($path)
            ->and(preg_match($pattern, $sources[$path]))->toBe(1, $path);
    }
});

test('ProjectAccess, PartnerAccess and Greenlight\'s recipients go through OnProject', function () {
    $sources = onProjectSources();
    foreach (['app/Domain/Slate/Services/ProjectAccess.php', 'app/Domain/Slate/Services/PartnerAccess.php', 'app/Domain/Slate/Services/GreenlightProjects.php'] as $path) {
        expect($sources[$path])->toContain('OnProject');
    }
});
