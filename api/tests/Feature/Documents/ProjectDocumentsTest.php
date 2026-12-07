<?php

use App\Domain\Identity\Models\User;
use App\Domain\Platform\Models\CompanyActivity;
use App\Domain\Platform\Models\CompanyFile;
use App\Domain\Platform\Storage\ObjectStore;
use App\Domain\Slate\Http\Resources\DocumentResource;
use App\Domain\Slate\Models\Project;
use App\Domain\Slate\Models\ProjectDocument;
use App\Domain\Slate\Models\ProjectMember;
use App\Domain\Tenancy\Models\Company;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Testing\PendingCommand;
use Symfony\Component\HttpFoundation\Response;

use function Pest\Laravel\artisan;
use function Pest\Laravel\deleteJson;
use function Pest\Laravel\getJson;
use function Pest\Laravel\patchJson;
use function Pest\Laravel\postJson;
use function Pest\Laravel\travel;

/*
| A project's documents through the API (P2-03 S3; D2–D7, D14, D15, D17, P15, P16). Real uploads to
| the SeaweedFS test bucket; the queue is sync, so a confirmed document is processed before the
| response. "Eligible in every way but one" for each rule.
*/

afterEach(fn () => clearStoragePrefixes('company-files/'));

const DOCX_TYPE = 'application/vnd.openxmlformats-officedocument.wordprocessingml.document';
const XLSX_TYPE = 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet';

/** @return array{acme: Company, project: Project, owner: User, h: array<string, string>} */
function acmeProject(): array
{
    $acme = makeCompany(['name' => 'Acme']);
    $owner = memberOf($acme, 'owner', ['name' => 'Olga Owner']);
    $project = makeProject($acme, ['title' => 'The Border', 'people' => [$owner]]);

    return ['acme' => $acme, 'project' => $project, 'owner' => $owner, 'h' => actingInCompany($owner, $acme)];
}

/**
 * @param  array<string, string>  $headers
 * @return list<string>
 */
function listedNames(Project $project, array $headers): array
{
    app('auth')->forgetGuards();
    $names = [];
    foreach ((array) getJson("/api/v1/projects/{$project->id}/documents", $headers)->assertOk()->json('data') as $d) {
        assert(is_array($d));
        $name = $d['label'] ?? $d['name'];
        $names[] = is_string($name) ? $name : '';
    }

    return $names;
}

test('an owner uploads a PDF into scripts: it is listed with its kind, pages, name and uploader, logged, and opens through a 60-second URL', function () {
    $s = acmeProject();
    // The confirm answers while the worker is queued (after the commit); the list then shows it ready.
    uploadTo($s['project'], $s['h'], 'scripts', pdfBytes(2), label: 'Episode 1')->assertStatus(202)->assertJsonPath('data.status', 'processing');
    app('auth')->forgetGuards();

    $list = getJson("/api/v1/projects/{$s['project']->id}/documents", $s['h'])->assertOk();
    /** @var array<string, mixed> $doc */
    $doc = $list->json('data.0');
    $docId = jsonString($list, 'data.0.id');
    expect($doc)->toMatchArray(['collection' => 'scripts', 'label' => 'Episode 1', 'name' => 'Guión.pdf', 'kind' => 'pdf', 'pages' => 2, 'status' => 'ready', 'aiReadable' => true, 'can' => ['manage' => true, 'remove' => true, 'transcribe' => true]])
        // P2-06: its one short line per page makes it a "scanned" PDF, which its owner company may transcribe.
        ->and($doc['reading'] ?? null)->toBe('scanned')
        ->and($list->json('data.0.addedBy.name'))->toBe('Olga Owner')
        ->and(array_column((array) $list->json('meta.collections'), 'key'))->toBe(['pitch_deck', 'scripts', 'bible', 'budget', 'general'])
        ->and($list->json('meta.perCollection'))->toBe(20)
        ->and((string) $list->getContent())->not->toContain('company-files/')
        ->and((string) $list->getContent())->not->toContain('X-Amz')
        ->and(inCompany($s['acme'], fn () => CompanyActivity::query()->where('event', 'project.document_added')->value('properties')))->toEqual(['collection' => 'scripts']);

    app('auth')->forgetGuards();
    $url = jsonString(getJson("/api/v1/projects/{$s['project']->id}/documents/{$docId}/url", $s['h'])->assertOk(), 'data.url');
    expect($url)->toContain('X-Amz-Expires=60')->toContain('response-content-disposition=inline')
        ->and(Http::get($url)->body())->toStartWith('%PDF-');
    app('auth')->forgetGuards();
    expect(jsonString(getJson("/api/v1/projects/{$s['project']->id}/documents/{$docId}/url?download=1", $s['h']), 'data.url'))->toContain('response-content-disposition=attachment');
});

test('W1: Word, PowerPoint, Excel, CSV, PDF and images are marked readable by Sícala ("Ask Sícala", Discuss); Keynote and an encrypted PDF are not', function () {
    $readable = fn (string $kind, bool $encrypted = false) => DocumentResource::aiReadable($kind, $encrypted);

    expect(array_map($readable, ['pdf', 'image', 'word', 'slides', 'sheet', 'csv']))->toBe([true, true, true, true, true, true])
        ->and($readable('keynote'))->toBeFalse()
        ->and($readable('file'))->toBeFalse()
        ->and($readable('pdf', true))->toBeFalse();
});

test('each collection takes its own types: a DOCX on budget, a CSV on scripts and a PPTX on general are refused before any row', function (string $collection, string $type, bool $ok) {
    $s = acmeProject();
    $response = postJson("/api/v1/projects/{$s['project']->id}/documents/uploads", ['collection' => $collection, 'contentType' => $type, 'sizeBytes' => 100, 'name' => 'x'], $s['h']);

    $ok ? $response->assertCreated() : $response->assertStatus(422)->assertJsonValidationErrors('contentType', 'error.fields');
    expect(inCompany($s['acme'], fn () => CompanyFile::query()->count()))->toBe($ok ? 1 : 0);
})->with([
    'DOCX on scripts' => ['scripts', DOCX_TYPE, true],
    'DOCX on budget' => ['budget', DOCX_TYPE, false],
    'XLSX on budget' => ['budget', XLSX_TYPE, true],
    'CSV on scripts' => ['scripts', 'text/csv', false],
    'PPTX on pitch deck' => ['pitch_deck', 'application/vnd.openxmlformats-officedocument.presentationml.presentation', true],
    'PPTX on general' => ['general', 'application/vnd.openxmlformats-officedocument.presentationml.presentation', false],
    'HTML anywhere' => ['general', 'text/html', false],
]);

test('20 documents per collection: the 21st is refused at request and at confirm; another collection still takes one', function () {
    $s = acmeProject();
    inCompany($s['acme'], function () use ($s) {
        for ($i = 1; $i <= 20; $i++) {
            $file = CompanyFile::query()->forceCreate(['company_id' => $s['acme']->id, 'collection' => 'project_document', 'status' => 'ready', 'declared_type' => 'application/pdf', 'declared_bytes' => 1, 's3_key' => 'company-files/'.$s['acme']->id.'/'.Str::uuid7()]);
            ProjectDocument::query()->create(['project_id' => $s['project']->id, 'file_id' => $file->id, 'collection' => 'scripts', 'position' => $i]);
        }
    });

    postJson("/api/v1/projects/{$s['project']->id}/documents/uploads", ['collection' => 'scripts', 'contentType' => 'application/pdf', 'sizeBytes' => 10], $s['h'])
        ->assertStatus(422)->assertJsonValidationErrors('collection', 'error.fields');
    app('auth')->forgetGuards();
    uploadTo($s['project'], $s['h'], 'bible', pdfBytes())->assertStatus(202);
});

test('D6, D17: an external lists every collection but budget, and gets 404 for a budget document\'s URL; the scripts document opens', function () {
    $s = acmeProject();
    uploadTo($s['project'], $s['h'], 'scripts', pdfBytes(), name: 'script.pdf')->assertStatus(202);
    app('auth')->forgetGuards();
    uploadTo($s['project'], $s['h'], 'budget', "item,amount\nCast,100\n", 'text/csv', 'budget.csv')->assertStatus(202);
    /** @var array<string, string> $ids */
    $ids = inCompany($s['acme'], fn () => ProjectDocument::query()->pluck('id', 'collection')->all());
    $external = memberOf($s['acme'], 'external');
    inCompany($s['acme'], fn () => ProjectMember::query()->create(['project_id' => $s['project']->id, 'user_id' => $external->id]));
    $h = actingInCompany($external, $s['acme']);

    app('auth')->forgetGuards();
    $list = getJson("/api/v1/projects/{$s['project']->id}/documents", $h)->assertOk();
    expect(array_column((array) $list->json('data'), 'collection'))->toBe(['scripts'])
        ->and(array_column((array) $list->json('meta.collections'), 'key'))->toBe(['pitch_deck', 'scripts', 'bible', 'general'])
        ->and($list->json('data.0.addedBy'))->toBeNull()
        ->and($list->json('data.0.can'))->toBe(['manage' => false, 'remove' => false, 'transcribe' => false]);
    app('auth')->forgetGuards();
    getJson("/api/v1/projects/{$s['project']->id}/documents/{$ids['budget']}/url", $h)->assertNotFound();
    app('auth')->forgetGuards();
    getJson("/api/v1/projects/{$s['project']->id}/documents/{$ids['scripts']}/url", $h)->assertOk();
    app('auth')->forgetGuards();
    postJson("/api/v1/projects/{$s['project']->id}/documents/uploads", ['collection' => 'scripts', 'contentType' => 'application/pdf', 'sizeBytes' => 10], $h)->assertForbidden();
    app('auth')->forgetGuards();
    deleteJson("/api/v1/projects/{$s['project']->id}/documents/{$ids['scripts']}", [], $h)->assertForbidden();
});

test('D7: a member on the project manages documents; a member not on it does not see the project (404)', function () {
    $s = acmeProject();
    $on = memberOf($s['acme'], 'member');
    $off = memberOf($s['acme'], 'member');
    inCompany($s['acme'], fn () => ProjectMember::query()->create(['project_id' => $s['project']->id, 'user_id' => $on->id]));

    uploadTo($s['project'], actingInCompany($on, $s['acme']), 'general', pdfBytes())->assertStatus(202);
    app('auth')->forgetGuards();
    postJson("/api/v1/projects/{$s['project']->id}/documents/uploads", ['collection' => 'general', 'contentType' => 'application/pdf', 'sizeBytes' => 10], actingInCompany($off, $s['acme']))->assertNotFound();
});

test('D7, P16: a partner with edit uploads (the owner\'s row, its company recorded), removes only its own; a read partner reads and cannot upload; the owner removes a partner\'s upload', function () {
    $s = acmeProject();
    $beta = makeCompany(['name' => 'Beta']);
    $bea = memberOf($beta, 'owner', ['name' => 'Bea Partner']);
    makePartnership($s['project'], $beta, 'edit');
    $bh = actingInCompany($bea, $beta);
    uploadTo($s['project'], $s['h'], 'scripts', pdfBytes(), name: 'owner.pdf')->assertStatus(202);
    app('auth')->forgetGuards();

    uploadTo($s['project'], $bh, 'bible', pdfBytes(), name: 'partner.pdf')->assertStatus(202);
    $theirs = inCompany($s['acme'], fn () => ProjectDocument::query()->where('collection', 'bible')->firstOrFail());
    $ours = inCompany($s['acme'], fn () => ProjectDocument::query()->where('collection', 'scripts')->firstOrFail());
    $file = inCompany($s['acme'], fn () => CompanyFile::query()->findOrFail($theirs->file_id));
    expect([$file->company_id, $file->uploaded_by, $theirs->added_by, $theirs->added_as_company_id])->toBe([$s['acme']->id, $bea->id, $bea->id, $beta->id])
        ->and(inCompany($beta, fn () => CompanyFile::query()->count()))->toBe(0);

    app('auth')->forgetGuards();
    $list = getJson("/api/v1/projects/{$s['project']->id}/documents", $bh)->assertOk();
    expect(array_column((array) $list->json('data'), 'addedBy'))->toBe([null, null])
        ->and(array_column((array) $list->json('data'), 'can'))->toBe([['manage' => true, 'remove' => false, 'transcribe' => false], ['manage' => true, 'remove' => true, 'transcribe' => false]]);
    app('auth')->forgetGuards();
    deleteJson("/api/v1/projects/{$s['project']->id}/documents/{$ours->id}", [], $bh)->assertForbidden();
    app('auth')->forgetGuards();
    deleteJson("/api/v1/projects/{$s['project']->id}/documents/{$theirs->id}", [], $bh)->assertNoContent();

    // Both logs (walk G2): the owner's with the partner company, the partner's own.
    expect(inCompany($s['acme'], fn () => CompanyActivity::query()->where('event', 'project.document_removed')->value('properties')))->toEqual(['collection' => 'bible', 'as_company_id' => $beta->id])
        // Ordered (P4 run 3 board: an unordered read of two rows can come back in either order).
        ->and(inCompany($beta, fn () => CompanyActivity::query()->orderBy('created_at')->orderBy('id')->pluck('event')->all()))->toBe(['project.document_added', 'project.document_removed']);

    // Read-only: reads, cannot upload.
    inCompany($s['acme'], fn () => DB::table('project_companies')->update(['access' => 'read']));
    app('auth')->forgetGuards();
    expect(listedNames($s['project'], $bh))->toBe(['owner.pdf']);
    // The policy itself says no (break-revert BR7); setter S7 would refuse the write too.
    app('auth')->forgetGuards();
    expect(array_column((array) getJson("/api/v1/projects/{$s['project']->id}/documents", $bh)->assertOk()->json('data'), 'can'))->toBe([['manage' => false, 'remove' => false, 'transcribe' => false]])
        ->and(getJson("/api/v1/projects/{$s['project']->id}", $bh)->assertOk()->json('data.can.manageDocuments'))->toBeFalse();
    app('auth')->forgetGuards();
    postJson("/api/v1/projects/{$s['project']->id}/documents/uploads", ['collection' => 'general', 'contentType' => 'application/pdf', 'sizeBytes' => 10], $bh)->assertForbidden();
    expect(inCompany($s['acme'], fn () => CompanyFile::query()->withTrashed()->count()))->toBe(2);

    // The owner removes a partner's upload.
    inCompany($s['acme'], fn () => DB::table('project_companies')->update(['access' => 'edit']));
    app('auth')->forgetGuards();
    uploadTo($s['project'], $bh, 'general', pdfBytes(), name: 'partner2.pdf')->assertStatus(202);
    $again = inCompany($s['acme'], fn () => ProjectDocument::query()->where('collection', 'general')->firstOrFail());
    app('auth')->forgetGuards();
    deleteJson("/api/v1/projects/{$s['project']->id}/documents/{$again->id}", [], $s['h'])->assertNoContent();
});

test('a third company gets 404 on the list, a URL, an upload, a confirm and a removal', function () {
    $s = acmeProject();
    uploadTo($s['project'], $s['h'], 'scripts', pdfBytes())->assertStatus(202);
    $doc = inCompany($s['acme'], fn () => ProjectDocument::query()->firstOrFail());
    $third = makeCompany();
    $h = actingInCompany(memberOf($third, 'owner'), $third);
    $base = "/api/v1/projects/{$s['project']->id}/documents";

    foreach ([
        fn () => getJson($base, $h),
        fn () => getJson("$base/{$doc->id}/url", $h),
        fn () => postJson("$base/uploads", ['collection' => 'scripts', 'contentType' => 'application/pdf', 'sizeBytes' => 10], $h),
        fn () => postJson("$base/uploads/{$doc->file_id}/confirm", ['collection' => 'scripts'], $h),
        fn () => deleteJson("$base/{$doc->id}", [], $h),
    ] as $call) {
        app('auth')->forgetGuards();
        $call()->assertNotFound();
    }
});

test('C5: an archived project answers 409 on upload, relabel and remove, and still opens its documents', function () {
    $s = acmeProject();
    uploadTo($s['project'], $s['h'], 'scripts', pdfBytes())->assertStatus(202);
    $doc = inCompany($s['acme'], fn () => ProjectDocument::query()->firstOrFail());
    inCompany($s['acme'], fn () => $s['project']->delete());
    $base = "/api/v1/projects/{$s['project']->id}/documents";

    foreach ([
        fn () => postJson("$base/uploads", ['collection' => 'scripts', 'contentType' => 'application/pdf', 'sizeBytes' => 10], $s['h']),
        fn () => patchJson("$base/{$doc->id}", ['label' => 'x'], $s['h']),
        fn () => deleteJson("$base/{$doc->id}", [], $s['h']),
    ] as $call) {
        app('auth')->forgetGuards();
        $call()->assertStatus(409)->assertJsonPath('error.code', 'project_archived');
    }
    app('auth')->forgetGuards();
    getJson("$base/{$doc->id}/url", $s['h'])->assertOk();
});

test('relabel and move up and down inside a collection are recorded', function () {
    $s = acmeProject();
    foreach (['One', 'Two', 'Three'] as $label) {
        app('auth')->forgetGuards();
        uploadTo($s['project'], $s['h'], 'scripts', pdfBytes(), label: $label)->assertStatus(202);
    }
    $three = inCompany($s['acme'], fn () => ProjectDocument::query()->where('label', 'Three')->firstOrFail());
    app('auth')->forgetGuards();
    patchJson("/api/v1/projects/{$s['project']->id}/documents/{$three->id}", ['move' => 'up'], $s['h'])->assertNoContent();
    app('auth')->forgetGuards();
    patchJson("/api/v1/projects/{$s['project']->id}/documents/{$three->id}", ['label' => 'Episode 3'], $s['h'])->assertNoContent();

    expect(listedNames($s['project'], $s['h']))->toBe(['One', 'Episode 3', 'Two'])
        ->and(inCompany($s['acme'], fn () => CompanyActivity::query()->whereIn('event', ['project.documents_reordered', 'project.document_relabelled'])->count()))->toBe(2);
});

test('a file the worker refuses is taken off the list, and its upload says why', function () {
    $s = acmeProject();
    $confirm = uploadTo($s['project'], $s['h'], 'scripts', docxBytes(macros: true), DOCX_TYPE, 'macro.docx');

    expect($confirm->status())->toBe(202)
        ->and(listedNames($s['project'], $s['h']))->toBe([])
        ->and(inCompany($s['acme'], fn () => ProjectDocument::query()->withTrashed()->firstOrFail()->trashed()))->toBeTrue();
    app('auth')->forgetGuards();
    getJson("/api/v1/projects/{$s['project']->id}/documents/uploads/".jsonString($confirm, 'data.id'), $s['h'])
        ->assertOk()->assertJsonPath('data.status', 'rejected')->assertJsonPath('data.reason', 'macros');
});

test('D14: removal is soft; files:prune deletes the object after 30 days, and keeps a file a live link names', function () {
    $s = acmeProject();
    uploadTo($s['project'], $s['h'], 'scripts', pdfBytes(), label: 'Gone')->assertStatus(202);
    app('auth')->forgetGuards();
    uploadTo($s['project'], $s['h'], 'scripts', pdfBytes(), label: 'Kept')->assertStatus(202);
    [$gone, $kept] = inCompany($s['acme'], fn () => [ProjectDocument::query()->where('label', 'Gone')->firstOrFail(), ProjectDocument::query()->where('label', 'Kept')->firstOrFail()]);
    app('auth')->forgetGuards();
    deleteJson("/api/v1/projects/{$s['project']->id}/documents/{$gone->id}", [], $s['h'])->assertNoContent();
    // A live link's file soft-deleted by mistake is still referenced: prune keeps it.
    inCompany($s['acme'], fn () => CompanyFile::query()->findOrFail($kept->file_id)->delete());
    travel(31)->days();

    $prune = artisan('files:prune');
    assert($prune instanceof PendingCommand);
    $prune->assertSuccessful()->run();

    $key = fn (string $id) => inCompany($s['acme'], fn () => CompanyFile::query()->withTrashed()->findOrFail($id)->originalKey());
    expect(app(ObjectStore::class)->head($key($gone->file_id)))->toBeNull()
        ->and(app(ObjectStore::class)->head($key($kept->file_id)))->not->toBeNull()
        ->and(inCompany($s['acme'], fn () => ProjectDocument::query()->withTrashed()->findOrFail($gone->id)->deleted_by))->toBe($s['owner']->id);
});
