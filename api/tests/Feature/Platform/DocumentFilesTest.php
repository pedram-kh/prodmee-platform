<?php

use App\Domain\Platform\Documents\DocumentChecker;
use App\Domain\Platform\Documents\DocumentRejected;
use App\Domain\Platform\Documents\FileSource;
use App\Domain\Platform\Documents\ZipDirectory;
use App\Domain\Platform\Enums\RejectionReason;
use App\Domain\Platform\Models\CompanyFile;
use App\Domain\Platform\Services\Exceptions\UploadWrongType;
use App\Domain\Platform\Services\Files;
use App\Domain\Platform\Storage\ObjectStore;
use App\Domain\Tenancy\Models\Company;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\PendingCommand;

use function Pest\Laravel\artisan;
use function Pest\Laravel\travel;

/*
| P2-03 S2: documents in the upload pipeline (D3, D5, C7). Each accepted type uploads, is checked
| from its content, kept as uploaded at <key>/original with its checksum; a file of each type renamed
| as another is refused; the ZIP reader refuses each crafted defect; download URLs carry the checked
| type and the forced disposition. Real objects in the SeaweedFS test bucket; the queue is sync.
*/

const DOCX = 'application/vnd.openxmlformats-officedocument.wordprocessingml.document';
const XLSX = 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet';
const PPTX = 'application/vnd.openxmlformats-officedocument.presentationml.presentation';
const KEYNOTE = 'application/vnd.apple.keynote';

/** @var list<string> */
$rejected = [];

beforeEach(function () use (&$rejected) {
    $rejected = [];
    app(Files::class)->onReady('project_document', fn () => null);
    app(Files::class)->onRejected('project_document', function (string $fileId) use (&$rejected) {
        $rejected[] = $fileId;
    });
});

afterEach(fn () => clearStoragePrefixes('company-files/'));

/** Upload $bytes as $type into a company's documents and confirm it; returns the file (refreshed). */
function uploadDocument(Company $company, string $bytes, string $type, string $name = 'Doc'): CompanyFile
{
    $user = memberOf($company, 'owner');

    return inCompany($company, function () use ($bytes, $type, $user, $name) {
        $ticket = app(Files::class)->requestUpload('project_document', $type, strlen($bytes), $user->id, $name);
        expect(postUploadForm($ticket->url, $ticket->fields, $bytes, $type))->toBe(204);
        try {
            app(Files::class)->confirmUpload('project_document', $ticket->id, $user->id);
        } catch (UploadWrongType) {
            // Refused at confirm: the row says so.
        }

        return CompanyFile::query()->findOrFail($ticket->id);
    });
}

test('every accepted type is checked and kept as uploaded at <key>/original, with its type, size, checksum and page count', function (string $type, Closure $bytes, array $meta) {
    /** @var Closure(): string $bytes */
    $acme = makeCompany();
    $content = $bytes();
    $file = uploadDocument($acme, $content, $type, "Ana García\x07 / budget.x");

    expect($file->status->value)->toBe('ready')
        ->and($file->mime_type)->toBe($type)
        ->and($file->size_bytes)->toBe(strlen($content))
        ->and($file->checksum)->toBe(hash('sha256', $content))
        ->and($file->original_name)->toBe('Ana García _ budget.x')
        ->and(app(ObjectStore::class)->get($file->originalKey()))->toBe($content)
        ->and(app(ObjectStore::class)->head($file->incomingKey()))->toBeNull()
        ->and(array_intersect_key($file->meta, $meta))->toBe($meta)
        ->and($file->objectKeys())->toContain($file->originalKey());
})->with([
    'PDF' => ['application/pdf', fn () => pdfBytes(3), ['pages' => 3, 'encrypted' => false]],
    'DOCX' => [DOCX, fn () => docxBytes(), ['entries' => 2]],
    'XLSX' => [XLSX, fn () => xlsxBytes(), ['entries' => 2]],
    'PPTX' => [PPTX, fn () => pptxBytes(), ['entries' => 2]],
    'Keynote' => [KEYNOTE, fn () => keynoteBytes(), ['entries' => 2]],
    'CSV' => ['text/csv', fn () => "title,budget\nLa frontera,5000000\n", ['characters' => 33]],
    'PNG' => ['image/png', fn () => (string) file_get_contents(base_path('tests/Fixtures/images/logo.png')), []],
    'JPEG' => ['image/jpeg', fn () => (string) file_get_contents(base_path('tests/Fixtures/images/photo-exif.jpg')), []],
]);

test('a file renamed as another type is refused, at confirm by its first bytes or in the worker by its content', function (string $type, Closure $bytes, string $reason) {
    /** @var Closure(): string $bytes */
    $file = uploadDocument(makeCompany(), $bytes(), $type);

    expect($file->status->value)->toBe('rejected')
        ->and($file->rejection_reason?->value)->toBe($reason)
        ->and(app(ObjectStore::class)->head($file->incomingKey()))->toBeNull()
        ->and(app(ObjectStore::class)->head($file->originalKey()))->toBeNull();
})->with([
    'HTML named .pdf' => ['application/pdf', fn () => '<html><script>alert(1)</script></html>', 'wrong_type'],
    'a PDF without %%EOF' => ['application/pdf', fn () => "%PDF-1.4\n1 0 obj << >> endobj\n", 'damaged'],
    'a PNG named .docx' => [DOCX, fn () => (string) file_get_contents(base_path('tests/Fixtures/images/logo.png')), 'wrong_type'],
    'an XLSX named .docx' => [DOCX, fn () => xlsxBytes(), 'wrong_type'],
    'a ZIP without the main part named .xlsx' => [XLSX, fn () => zipBytes(['[Content_Types].xml' => '<Types/>']), 'wrong_type'],
    'a DOCX with macros' => [DOCX, fn () => docxBytes(macros: true), 'macros'],
    'a PPTX named .key' => [KEYNOTE, fn () => pptxBytes(), 'wrong_type'],
    'a CSV with a NUL byte' => ['text/csv', fn () => "a,b\n\0,c\n", 'wrong_type'],
    'a CSV that is not UTF-8' => ['text/csv', fn () => "a,b\n\xFF\xFE,c\n", 'wrong_type'],
    'a PDF named .png' => ['image/png', fn () => pdfBytes(), 'wrong_type'],
    'a PNG named .jpg' => ['image/jpeg', fn () => (string) file_get_contents(base_path('tests/Fixtures/images/logo.png')), 'wrong_type'],
]);

test('a refused upload tells the owning domain (onRejected), at confirm and in the worker', function () use (&$rejected) {
    $atConfirm = uploadDocument(makeCompany(), '<html></html>', 'application/pdf');
    $inWorker = uploadDocument(makeCompany(), docxBytes(macros: true), DOCX);

    expect($rejected)->toBe([$atConfirm->id, $inWorker->id]);
});

test('C7: the ZIP reader refuses each crafted defect', function (string $broken, RejectionReason $reason) {
    $refused = null;
    try {
        ZipDirectory::names(docxBytes($broken), 50 * 1024 * 1024, 10_000);
    } catch (DocumentRejected $e) {
        $refused = $e->reason;
    }

    expect($refused)->toBe($reason);
})->with([
    'encrypted' => ['encrypt', RejectionReason::Encrypted],
    'multi-disk' => ['multidisk', RejectionReason::Damaged],
    'ZIP64 counts' => ['zip64', RejectionReason::Damaged],
    'ZIP64 locator' => ['zip64locator', RejectionReason::Damaged],
    'directory offset outside' => ['badoffset', RejectionReason::Damaged],
    'count does not match' => ['count', RejectionReason::Damaged],
    'local header with another name' => ['localname', RejectionReason::Damaged],
    'bytes after the end record' => ['trailing', RejectionReason::Damaged],
    'an entry name with ..' => ['traversal', RejectionReason::Damaged],
]);

test('C7: an archive over the size limit or with too many entries is refused before reading; a sound one is read', function () {
    $sound = docxBytes();
    $tooBig = fn () => ZipDirectory::names($sound, strlen($sound) - 1, 10_000);
    $tooMany = fn () => ZipDirectory::names($sound, 50 * 1024 * 1024, 1);

    expect(ZipDirectory::names($sound, strlen($sound), 2))->toBe(['[Content_Types].xml', 'word/document.xml'])
        ->and($tooBig)->toThrow(DocumentRejected::class, 'too_large')
        ->and($tooMany)->toThrow(DocumentRejected::class, 'damaged');
});

test('the size limit is per type: an image over 20 MB is refused at the request, a 500 MB PDF is not (LEGACY-01 Q6)', function () {
    $acme = makeCompany();
    $user = memberOf($acme, 'owner');
    $request = fn (string $type, int $bytes) => inCompany($acme, fn () => app(Files::class)->collection('project_document')->maxBytesFor($type) >= $bytes);
    $sicala = fn (string $type, int $bytes) => inCompany($acme, fn () => app(Files::class)->collection('sicala_attachment')->maxBytesFor($type) >= $bytes);

    expect($request('image/png', 20 * 1024 * 1024))->toBeTrue()
        ->and($request('image/png', 20 * 1024 * 1024 + 1))->toBeFalse()
        ->and($request('application/pdf', 21 * 1024 * 1024))->toBeTrue()
        ->and($request('application/pdf', 500 * 1024 * 1024))->toBeTrue()
        ->and($request('application/pdf', 500 * 1024 * 1024 + 1))->toBeFalse()
        ->and($sicala('application/pdf', 50 * 1024 * 1024))->toBeTrue()
        ->and($sicala('application/pdf', 50 * 1024 * 1024 + 1))->toBeFalse()
        ->and($user)->not->toBeNull();
});

test('a download URL carries the checked type, inline only for PDF and images, attachment otherwise, valid 60 seconds', function () {
    $acme = makeCompany();
    $pdf = uploadDocument($acme, pdfBytes(), 'application/pdf', 'Guión 1.pdf');
    $docx = uploadDocument($acme, docxBytes(), DOCX, 'Bible.docx');
    [$pdfFacts, $docxFacts] = inCompany($acme, fn () => [
        app(Files::class)->documents('project_document', [$pdf->id])[$pdf->id],
        app(Files::class)->documents('project_document', [$docx->id])[$docx->id],
    ]);

    $inline = app(Files::class)->documentUrl($pdfFacts, false);
    $download = app(Files::class)->documentUrl($pdfFacts, true);
    $word = app(Files::class)->documentUrl($docxFacts, false);
    parse_str((string) parse_url($inline, PHP_URL_QUERY), $q);

    expect($q['response-content-type'] ?? null)->toBe('application/pdf')
        ->and($q['response-content-disposition'] ?? null)->toStartWith('inline;')->toContain("filename*=UTF-8''Gui%C3%B3n%201.pdf")
        ->and($q['X-Amz-Expires'] ?? null)->toBe('60')
        ->and(urldecode((string) parse_url($download, PHP_URL_QUERY)))->toContain('response-content-disposition=attachment;')
        ->and(urldecode((string) parse_url($word, PHP_URL_QUERY)))->toContain('response-content-disposition=attachment;')
        ->and(Http::get($inline)->header('Content-Type'))->toBe('application/pdf')
        ->and(Http::get($word)->header('Content-Disposition'))->toStartWith('attachment;');
});

test('facts are read in the current company only; documentsIn reads one named company (X5b)', function () {
    $acme = makeCompany();
    $beta = makeCompany();
    $file = uploadDocument($acme, pdfBytes(2), 'application/pdf');

    expect(inCompany($beta, fn () => app(Files::class)->documents('project_document', [$file->id])))->toBe([])
        ->and(inCompany($beta, fn () => app(Files::class)->documentsIn($acme->id, 'project_document', [$file->id])[$file->id]->pages))->toBe(2)
        ->and(inCompany($beta, fn () => app(Files::class)->documentsIn($beta->id, 'project_document', [$file->id])))->toBe([]);
});

test('files:prune removes a removed document\'s original object after the retention', function () {
    $acme = makeCompany();
    $file = uploadDocument($acme, pdfBytes(), 'application/pdf');
    // Without a reference check every file counts as referenced (FileCollections); Slate registers its own.
    app(Files::class)->referencedBy('project_document', fn () => []);
    inCompany($acme, fn () => app(Files::class)->remove('project_document', $file->id));
    travel(31)->days();

    $prune = artisan('files:prune');
    assert($prune instanceof PendingCommand);
    $prune->assertSuccessful()->run();

    expect(app(ObjectStore::class)->head($file->originalKey()))->toBeNull()
        ->and(CompanyFile::query()->withoutGlobalScopes()->withTrashed()->findOrFail($file->id)->purged_at)->not->toBeNull();
});

test('LEGACY-01 Q6: the checks read a file on disk in chunks and agree with the checks in memory, across a chunk boundary', function () {
    $pdf = pdfBytes(3);
    $at = (int) strpos($pdf, '/Type /Page /Parent');
    $filler = DocumentChecker::CHUNK - 6 - $at; // the first page's marker now straddles the first chunk's end
    $big = "%PDF-1.4\n%".str_repeat('x', $filler)."\n".substr($pdf, 9);
    expect(strlen($big))->toBeGreaterThan(DocumentChecker::CHUNK);

    $path = (string) tempnam(sys_get_temp_dir(), 'pdf');
    file_put_contents($path, $big);
    $collection = app(Files::class)->collection('project_document');
    $onDisk = app(DocumentChecker::class)->check(new FileSource($path), 'application/pdf', $collection);
    $inMemory = app(DocumentChecker::class)->check($big, 'application/pdf', $collection);
    expect($onDisk)->toBe($inMemory)->and($onDisk['pages'] ?? null)->toBe(3);

    $docx = docxBytes();
    file_put_contents($path, $docx);
    expect(ZipDirectory::names(new FileSource($path), 50 * 1024 * 1024, 10_000))->toBe(ZipDirectory::names($docx, 50 * 1024 * 1024, 10_000));
    unlink($path);
});
