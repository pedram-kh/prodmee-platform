<?php

use App\Domain\Platform\Models\CompanyActivity;
use App\Domain\Platform\Models\CompanyFile;
use App\Domain\Platform\Storage\ObjectStore;
use App\Domain\Slate\Models\Project;
use App\Domain\Slate\Models\ProjectMember;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\PendingCommand;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;

use function Pest\Laravel\artisan;
use function Pest\Laravel\deleteJson;
use function Pest\Laravel\getJson;
use function Pest\Laravel\postJson;
use function Pest\Laravel\travel;

/*
| A project's cover (P2-03 S4; D8, D15, P9): the image path with a 640 × 280 card strip and a hero
| within 1,600 × 900; set when the worker has it ready; a partner with edit sets one, only the owner's
| people remove it; every audience sees it.
*/

afterEach(fn () => clearStoragePrefixes('company-files/'));

function pngOf(int $width, int $height): string
{
    $image = imagecreatetruecolor(max(1, $width), max(1, $height));
    assert($image instanceof GdImage);
    imagefill($image, 0, 0, (int) imagecolorallocate($image, 200, 40, 40));
    ob_start();
    imagepng($image);

    return (string) ob_get_clean();
}

/**
 * @param  array<string, string>  $headers
 * @return TestResponse<Response>
 */
function uploadCover(Project $project, array $headers, string $bytes): TestResponse
{
    $ticket = postJson("/api/v1/projects/{$project->id}/cover/uploads", ['contentType' => 'image/png', 'sizeBytes' => strlen($bytes)], $headers);
    if ($ticket->status() !== 201) {
        return $ticket;
    }
    /** @var array<string, string> $fields */
    $fields = $ticket->json('data.fields');
    expect(postUploadForm(jsonString($ticket, 'data.url'), $fields, $bytes, 'image/png'))->toBe(204);
    app('auth')->forgetGuards();

    return postJson("/api/v1/projects/{$project->id}/cover/uploads/".jsonString($ticket, 'data.id').'/confirm', [], $headers);
}

/** @return array{0: int, 1: int} */
function dimensionsAt(string $url): array
{
    $info = getimagesizefromstring((string) Http::get($url)->body());
    assert($info !== false);

    return [$info[0], $info[1]];
}

test('an owner sets a cover: a 640 × 280 card strip and a hero within 1,600 × 900, on the page and the card; replacing it removes the old file', function () {
    $acme = makeCompany();
    $owner = memberOf($acme, 'owner');
    $project = makeProject($acme, ['people' => [$owner]]);
    $h = actingInCompany($owner, $acme);

    uploadCover($project, $h, pngOf(2400, 1600))->assertStatus(202);
    $first = inCompany($acme, fn () => Project::query()->findOrFail($project->id)->cover_file_id);
    app('auth')->forgetGuards();
    $page = getJson("/api/v1/projects/{$project->id}", $h)->assertOk();

    expect($first)->not->toBeNull()
        ->and(dimensionsAt(jsonString($page, 'data.cover.card')))->toBe([640, 280])
        ->and(dimensionsAt(jsonString($page, 'data.cover.hero')))->toBe([1350, 900])
        ->and($page->json('data.can.removeCover'))->toBeTrue()
        ->and(inCompany($acme, fn () => CompanyActivity::query()->where('event', 'project.cover_set')->count()))->toBe(1);
    app('auth')->forgetGuards();
    expect(getJson('/api/v1/projects', $h)->assertOk()->json('data.0.cover.card'))->toBeString();

    app('auth')->forgetGuards();
    uploadCover($project, $h, pngOf(800, 800))->assertStatus(202);
    $second = inCompany($acme, fn () => Project::query()->findOrFail($project->id)->cover_file_id);
    expect($second)->not->toBe($first)
        ->and(inCompany($acme, fn () => CompanyFile::query()->withTrashed()->findOrFail($first)->trashed()))->toBeTrue();
});

test('a partner with edit sets a cover (both logs) but cannot remove it; the owner removes it; an external and a read partner see it and cannot set one', function () {
    $acme = makeCompany();
    $owner = memberOf($acme, 'owner');
    $project = makeProject($acme, ['people' => [$owner]]);
    $beta = makeCompany();
    $bea = memberOf($beta, 'owner');
    makePartnership($project, $beta, 'edit');
    $bh = actingInCompany($bea, $beta);

    uploadCover($project, $bh, pngOf(1000, 600))->assertStatus(202);
    $file = inCompany($acme, fn () => CompanyFile::query()->findOrFail(Project::query()->findOrFail($project->id)->cover_file_id));
    expect([$file->company_id, $file->uploaded_by])->toBe([$acme->id, $bea->id])
        ->and(inCompany($beta, fn () => CompanyActivity::query()->pluck('event')->all()))->toBe(['project.cover_set']);

    app('auth')->forgetGuards();
    $page = getJson("/api/v1/projects/{$project->id}", $bh)->assertOk();
    expect($page->json('data.cover.card'))->toBeString()->and($page->json('data.can.removeCover'))->toBeFalse();
    app('auth')->forgetGuards();
    deleteJson("/api/v1/projects/{$project->id}/cover", [], $bh)->assertForbidden();

    $external = memberOf($acme, 'external');
    inCompany($acme, fn () => ProjectMember::query()->create(['project_id' => $project->id, 'user_id' => $external->id]));
    $eh = actingInCompany($external, $acme);
    app('auth')->forgetGuards();
    expect(getJson("/api/v1/projects/{$project->id}", $eh)->assertOk()->json('data.cover.hero'))->toBeString();
    app('auth')->forgetGuards();
    postJson("/api/v1/projects/{$project->id}/cover/uploads", ['contentType' => 'image/png', 'sizeBytes' => 10], $eh)->assertForbidden();
    inCompany($acme, fn () => DB::table('project_companies')->update(['access' => 'read']));
    app('auth')->forgetGuards();
    postJson("/api/v1/projects/{$project->id}/cover/uploads", ['contentType' => 'image/png', 'sizeBytes' => 10], $bh)->assertForbidden();

    app('auth')->forgetGuards();
    deleteJson("/api/v1/projects/{$project->id}/cover", [], actingInCompany($owner, $acme))->assertNoContent();
    expect(inCompany($acme, fn () => Project::query()->findOrFail($project->id)->cover_file_id))->toBeNull()
        ->and(inCompany($acme, fn () => CompanyActivity::query()->where('event', 'project.cover_removed')->count()))->toBe(1);
});

test('a third company gets 404; an archived project answers 409; a PDF is not a cover', function () {
    $acme = makeCompany();
    $owner = memberOf($acme, 'owner');
    $project = makeProject($acme, ['people' => [$owner]]);
    $third = makeCompany();

    postJson("/api/v1/projects/{$project->id}/cover/uploads", ['contentType' => 'image/png', 'sizeBytes' => 10], actingInCompany(memberOf($third, 'owner'), $third))->assertNotFound();
    app('auth')->forgetGuards();
    postJson("/api/v1/projects/{$project->id}/cover/uploads", ['contentType' => 'application/pdf', 'sizeBytes' => 10], actingInCompany($owner, $acme))->assertStatus(422);
    inCompany($acme, fn () => $project->delete());
    app('auth')->forgetGuards();
    postJson("/api/v1/projects/{$project->id}/cover/uploads", ['contentType' => 'image/png', 'sizeBytes' => 10], actingInCompany($owner, $acme))->assertStatus(409);
});

test('files:prune keeps the cover in use and removes a replaced one after 30 days', function () {
    $acme = makeCompany();
    $owner = memberOf($acme, 'owner');
    $project = makeProject($acme, ['people' => [$owner]]);
    $h = actingInCompany($owner, $acme);
    uploadCover($project, $h, pngOf(700, 400))->assertStatus(202);
    $old = inCompany($acme, fn () => Project::query()->findOrFail($project->id)->cover_file_id);
    app('auth')->forgetGuards();
    uploadCover($project, $h, pngOf(700, 400))->assertStatus(202);
    $current = inCompany($acme, fn () => Project::query()->findOrFail($project->id)->cover_file_id);
    // The cover in use, soft-deleted by mistake, is still referenced.
    inCompany($acme, fn () => CompanyFile::query()->findOrFail($current)->delete());
    travel(31)->days();

    $prune = artisan('files:prune');
    assert($prune instanceof PendingCommand);
    $prune->assertSuccessful()->run();

    $sm = fn (string $id) => inCompany($acme, fn () => CompanyFile::query()->withTrashed()->findOrFail($id)->variantKey('sm'));
    expect(app(ObjectStore::class)->head($sm((string) $old)))->toBeNull()
        ->and(app(ObjectStore::class)->head($sm((string) $current)))->not->toBeNull();
});
