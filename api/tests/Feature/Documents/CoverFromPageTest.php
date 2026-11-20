<?php

use App\Domain\Platform\Models\CompanyFile;
use App\Domain\Platform\Storage\ObjectStore;
use App\Domain\Sicala\Conversations\ToolExecutor;
use App\Domain\Slate\Models\Project;
use App\Domain\Slate\Models\ProjectDocument;
use App\Domain\Tenancy\Models\Company;

use function Pest\Laravel\getJson;
use function Pest\Laravel\postJson;

/*
| P2-06 C-S6 (QC6 = C, DC-10 = A): a cover from a page of a project's PDF. The worker renders the
| first pages as thumbnails (kept as objects), and the chosen page at 1,600 px, which then goes through
| the image pipeline as a cover upload would; set_project_cover proposes the same.
*/

afterEach(fn () => clearStoragePrefixes('company-files/'));

/** @return array{acme: Company, project: Project, h: array<string, string>, document: string} */
function projectWithPdf(int $pages = 3, string $collection = 'pitch_deck', ?string $bytes = null): array
{
    $acme = makeCompany();
    $owner = memberOf($acme, 'owner', ['locale' => 'en']);
    $project = makeProject($acme, ['title' => 'Faro', 'people' => [$owner]]);
    $h = actingInCompany($owner, $acme);
    uploadTo($project, $h, $collection, $bytes ?? pdfWithPages(array_map(fn (int $n) => pageText($n), range(1, $pages))), name: 'deck.pdf')->assertStatus(202);
    app('auth')->forgetGuards();

    $document = inCompany($acme, fn () => ProjectDocument::query()->latest('created_at')->value('id'));

    return ['acme' => $acme, 'project' => $project, 'h' => $h, 'document' => is_string($document) ? $document : ''];
}

test('thumbnails: the first ask starts the rendering; then each page\'s picture, kept as an object', function () {
    $s = projectWithPdf();
    $url = "/api/v1/projects/{$s['project']->id}/documents/{$s['document']}/pages";

    expect(getJson($url, $s['h'])->assertOk()->json('data'))->toBe(['status' => 'rendering', 'pages' => []]);
    app('auth')->forgetGuards();
    $ready = getJson($url, $s['h'])->assertOk();

    expect($ready->json('data.status'))->toBe('ready')->and(array_column((array) $ready->json('data.pages'), 'page'))->toBe([1, 2, 3])
        ->and(jsonString($ready, 'data.pages.0.url'))->toContain('page-1.jpg');
    $key = inCompany($s['acme'], fn () => CompanyFile::query()->where('collection', 'project_document')->sole()->s3_key);
    expect(substr((string) app(ObjectStore::class)->get($key.'/page-3.jpg'), 0, 3))->toBe("\xFF\xD8\xFF");
});

test('a page becomes the cover through the image pipeline (WebP variants), as an upload would', function () {
    $s = projectWithPdf();

    postJson("/api/v1/projects/{$s['project']->id}/cover/from-page", ['documentId' => $s['document'], 'page' => 2], $s['h'])->assertStatus(202);

    $project = inCompany($s['acme'], fn () => Project::query()->findOrFail($s['project']->id));
    $cover = inCompany($s['acme'], fn () => CompanyFile::query()->findOrFail($project->cover_file_id));
    expect([$cover->collection, $cover->status->value, $cover->mime_type, $cover->meta['variants'] ?? null])->toBe(['project_cover', 'ready', 'image/webp', ['lg', 'sm']])
        ->and($cover->meta['width'] ?? 0)->toBeLessThanOrEqual(1600);
});

test('refused: a page the PDF has not, a password-protected PDF; an external manages no documents', function () {
    $s = projectWithPdf(2);
    postJson("/api/v1/projects/{$s['project']->id}/cover/from-page", ['documentId' => $s['document'], 'page' => 3], $s['h'])->assertStatus(422);
    $locked = projectWithPdf(bytes: (string) file_get_contents(base_path('tests/Fixtures/documents/protected.pdf')));
    app('auth')->forgetGuards();
    postJson("/api/v1/projects/{$locked['project']->id}/cover/from-page", ['documentId' => $locked['document'], 'page' => 1], $locked['h'])->assertStatus(422);
    app('auth')->forgetGuards();
    expect(getJson("/api/v1/projects/{$locked['project']->id}/documents/{$locked['document']}/pages", $locked['h'])->json('data.status'))->toBe('unavailable');

    $ext = memberOf($s['acme'], 'external');
    onProject($s['project'], $ext);
    app('auth')->forgetGuards();
    postJson("/api/v1/projects/{$s['project']->id}/cover/from-page", ['documentId' => $s['document'], 'page' => 1], actingInCompany($ext, $s['acme']))->assertForbidden();
    expect(inCompany($s['acme'], fn () => Project::query()->findOrFail($s['project']->id)->cover_file_id))->toBeNull();
});

test('set_project_cover: the card names the project, the document and the page; a partner with edit sets it through S7', function () {
    $s = projectWithPdf();
    $beta = makeCompany();
    $bea = memberOf($beta, 'owner', ['locale' => 'en']);
    makePartnership($s['project'], $beta, 'edit');
    $input = ['projectId' => $s['project']->id, 'documentId' => $s['document'], 'page' => 1];

    $outcome = asMemberOf($beta, $bea, function () use ($bea, $beta, $input): array {
        $context = toolContext($bea, $beta);
        $executor = app(ToolExecutor::class);
        $check = $executor->check('set_project_cover', $input, $context);
        if (! $check['ok']) {
            throw new RuntimeException($check['error']);
        }

        return ['summary' => $check['tool']->summary($check['arguments'], $context), 'run' => $executor->run($check['tool'], $check['arguments'], $context)];
    });

    expect($outcome['summary'])->toBe(['project' => 'Faro', 'document' => 'deck.pdf', 'page' => 'Page 1'])
        ->and($outcome['run']['ok'])->toBeTrue();
    $project = inCompany($s['acme'], fn () => Project::query()->findOrFail($s['project']->id));
    expect(inCompany($s['acme'], fn () => CompanyFile::query()->findOrFail($project->cover_file_id)->company_id))->toBe($s['acme']->id);
});
