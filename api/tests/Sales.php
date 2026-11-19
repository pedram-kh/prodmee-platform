<?php

use App\Domain\Platform\Models\CompanyFile;
use App\Domain\Slate\Models\Buyer;
use App\Domain\Slate\Models\Pitch;
use App\Domain\Slate\Models\Project;
use App\Domain\Slate\Models\ProjectDocument;
use App\Domain\Slate\Models\ProjectShareLink;
use App\Domain\Slate\Models\Showcase;
use App\Domain\Slate\Models\ShowcaseProject;
use App\Domain\Slate\Services\ShareTokens;
use App\Domain\Tenancy\Models\Company;
use Illuminate\Support\Str;

/*
| Test builders for P2-04: buyers, pitches, share links and showcases, written directly inside
| their company (the API is tested on its own).
*/

/** @param  array<string, mixed>  $attributes */
function makeBuyer(Company $company, array $attributes = []): Buyer
{
    return inCompany($company, fn () => Buyer::query()->create($attributes + ['platform' => 'Netflix '.uniqid()]));
}

/** @param  array<string, mixed>  $attributes */
function makePitch(Project $project, Buyer $buyer, array $attributes = []): Pitch
{
    return inCompany($project->company_id, fn () => Pitch::query()->create($attributes + ['project_id' => $project->id, 'buyer_id' => $buyer->id]));
}

/**
 * A live share link and its token.
 *
 * @param  array<string, mixed>  $attributes
 * @return array{0: ProjectShareLink, 1: string}
 */
function makeShareLink(Project $project, array $attributes = []): array
{
    $t = ShareTokens::make(ShareTokens::SHARE);
    $link = inCompany($project->company_id, function () use ($project, $t, $attributes) {
        $link = new ProjectShareLink;
        $link->forceFill($attributes + ['project_id' => $project->id, 'token_hash' => $t['hash'], 'token_encrypted' => $t['encrypted']])->save();

        return $link;
    });

    return [$link, $t['token']];
}

/**
 * A showcase of these projects (in order) and its token.
 *
 * @param  list<Project>  $projects
 * @param  array<string, mixed>  $attributes
 * @return array{0: Showcase, 1: string}
 */
function makeShowcase(Company $company, array $projects, array $attributes = []): array
{
    $t = ShareTokens::make(ShareTokens::SHOWCASE);
    $showcase = inCompany($company, function () use ($t, $projects, $attributes) {
        $showcase = new Showcase;
        $showcase->forceFill($attributes + ['title' => 'Slate for buyers', 'token_hash' => $t['hash'], 'token_encrypted' => $t['encrypted']])->save();
        foreach ($projects as $i => $project) {
            ShowcaseProject::query()->create(['showcase_id' => $showcase->id, 'project_id' => $project->id, 'position' => $i + 1]);
        }

        return $showcase;
    });

    return [$showcase, $t['token']];
}

/** A ready PDF in a project's collection, as the documents endpoint would link it; `addedAs` a partner. */
function projectDocument(Project $project, string $collection, ?Company $addedAs = null, string $name = 'Deck.pdf'): ProjectDocument
{
    $company = Company::query()->findOrFail($project->company_id);
    $file = storedDocument($company, pdfBytes(), 'application/pdf', $name);
    expect($file->ready())->toBeTrue();

    return inCompany($company, fn () => ProjectDocument::query()->create([
        'project_id' => $project->id, 'file_id' => $file->id, 'collection' => $collection, 'position' => 1,
        'added_as_company_id' => $addedAs?->id,
    ]));
}

/**
 * Gives a company a ready logo (P2-04 re-walk R3): its file row and companies.logo_file_id. The
 * public pages sign the logo's URLs by key convention, so no object is needed.
 */
function withLogo(Company $company): CompanyFile
{
    $owner = memberOf($company, 'owner');
    $file = inCompany($company, function () use ($company, $owner) {
        $id = (string) Str::uuid7();
        $file = new CompanyFile(['collection' => 'company_logo', 'declared_type' => 'image/png', 'declared_bytes' => 10,
            's3_key' => CompanyFile::baseKey('company', $company->id, $id), 'uploaded_by' => $owner->id]);
        $file->id = $id;
        $file->forceFill(['status' => 'ready', 'meta' => ['variants' => ['lg', 'sm']]])->save();

        return $file;
    });
    Company::query()->whereKey($company->id)->update(['logo_file_id' => $file->id]);

    return $file;
}
