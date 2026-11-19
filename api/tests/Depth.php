<?php

use App\Domain\Identity\Models\User;
use App\Domain\Slate\Models\Project;
use App\Domain\Tenancy\Models\Company;

/*
| Test builders for P2-05: one project seen by every audience, so each depth section is tested for
| each audience, eligible in every way but one.
*/

/**
 * @param  array<string, mixed>  $projectAttributes
 * @return array{acme: Company, project: Project, owner: User, member: User, outsider: User, external: User, reader: User, editor: User, readCo: Company, editCo: Company, as: Closure(string): array<string, string>}
 */
function depthWorld(array $projectAttributes = []): array
{
    $acme = makeCompany(['name' => 'Acme Films']);
    $owner = memberOf($acme, 'owner');
    $member = memberOf($acme, 'member');
    $outsider = memberOf($acme, 'member');
    $external = memberOf($acme, 'external');
    /** @var array<string, mixed> $attributes */
    $attributes = $projectAttributes + ['title' => 'Costa Norte', 'people' => [$member, $external]];
    $project = makeProject($acme, $attributes);
    $readCo = makeCompany(['name' => 'Read Pictures']);
    $editCo = makeCompany(['name' => 'Edit Studio']);
    $reader = memberOf($readCo, 'owner');
    $editor = memberOf($editCo, 'owner');
    makePartnership($project, $readCo, 'read');
    makePartnership($project, $editCo, 'edit');
    $people = ['owner' => [$owner, $acme], 'member' => [$member, $acme], 'outsider' => [$outsider, $acme], 'external' => [$external, $acme], 'reader' => [$reader, $readCo], 'editor' => [$editor, $editCo]];

    return [
        'acme' => $acme, 'project' => $project, 'owner' => $owner, 'member' => $member, 'outsider' => $outsider,
        'external' => $external, 'reader' => $reader, 'editor' => $editor, 'readCo' => $readCo, 'editCo' => $editCo,
        'as' => fn (string $who) => actingInCompany($people[$who][0], $people[$who][1]),
    ];
}
