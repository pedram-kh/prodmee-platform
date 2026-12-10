<?php

use App\Domain\Platform\Documents\PdfReader;
use App\Domain\Platform\Documents\PopplerRunner;
use App\Domain\Platform\Models\CompanyFile;
use App\Domain\Platform\Services\DocumentPages;
use App\Domain\Platform\Storage\ObjectStore;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

/*
| P2-06 C-S3 (D-C4, DC-1, DC-5 = A, DC-11 = A, C7, CQ3 = A): the worker reads a PDF with poppler.
| The page count comes from pdfinfo, the whole text from pdftotext (kept as <key>/text), and each
| PDF is "text", "mixed" or "scanned". Password-protected and damaged PDFs are told apart, never a
| crash. The process runs with an argument list, an empty environment, a timeout and an output cap.
*/

/** @return array<string, mixed> */
function fileMeta(string $companyId, string $fileId): array
{
    return inCompany($companyId, fn () => CompanyFile::query()->findOrFail($fileId)->meta ?? []);
}

/** A runner with its binaries from tests/Fixtures/bin/$which (stand-ins). */
function standInPoppler(string $which): void
{
    config(['prodmee.files.pdf.bin_dir' => base_path('tests/Fixtures/bin/'.$which)]);
}

function scratchDir(): string
{
    $dir = sys_get_temp_dir().'/prodmee-test-'.Str::random(8);
    File::ensureDirectoryExists($dir);

    return $dir;
}

beforeEach(function () {
    if (! app(PopplerRunner::class)->available()) {
        throw new RuntimeException('poppler-utils is not installed: brew install poppler, or apt-get install poppler-utils');
    }
});

test('a text PDF beyond 120 pages: every page counted by pdfinfo, the whole text kept, "text"', function () {
    $company = makeCompany();
    $texts = array_map(fn (int $n) => pageText($n), range(1, 130));
    $doc = storedDocument($company, pdfWithPages($texts), 'application/pdf', 'long.pdf');

    $meta = fileMeta($company->id, $doc->id);
    expect($meta)->toMatchArray(['pdf' => 'ok', 'pages' => 130, 'encrypted' => false, 'text' => 'text', 'text_pages' => 130, 'text_object' => true]);
    $text = (string) app(ObjectStore::class)->get($doc->key.'/text');
    expect($text)->toContain('Page 1 The keeper')->toContain('Page 130 The keeper')
        ->and($meta['text_chars'])->toBe(mb_strlen($text));
});

test('pdfinfo counts the pages of an object-stream PDF, which P2-03\'s pattern could not', function () {
    $company = makeCompany();
    $doc = storedDocument($company, objectStreamPdf(7), 'application/pdf', 'compressed.pdf');

    expect(fileMeta($company->id, $doc->id))->toMatchArray(['pdf' => 'ok', 'pages' => 7])
        ->and(preg_match_all('#/Type\s*/Page(?![a-zA-Z])#', objectStreamPdf(7)))->toBe(0);
});

test('scanned and mixed: pages without text are told apart (200 characters a page, 20% of pages)', function () {
    $company = makeCompany();
    $scanned = storedDocument($company, pdfWithPages([null, null, null, null, null, pageText(6)]), 'application/pdf', 'scan.pdf');
    $mixed = storedDocument($company, pdfWithPages([pageText(1), null, pageText(3), null]), 'application/pdf', 'mixed.pdf');
    $short = storedDocument($company, pdfWithPages(['Too short to count']), 'application/pdf', 'short.pdf');

    expect(fileMeta($company->id, $scanned->id))->toMatchArray(['text' => 'scanned', 'text_pages' => 1, 'pages' => 6])
        ->and(fileMeta($company->id, $mixed->id))->toMatchArray(['text' => 'mixed', 'text_pages' => 2, 'pages' => 4])
        ->and(fileMeta($company->id, $short->id))->toMatchArray(['text' => 'scanned', 'text_pages' => 0]);
});

test('C7: a password-protected PDF is "protected", a damaged one "unreadable"; both are kept, no text, no crash', function () {
    $company = makeCompany();
    $protected = storedDocument($company, (string) file_get_contents(base_path('tests/Fixtures/documents/protected.pdf')), 'application/pdf', 'locked.pdf');
    $damaged = storedDocument($company, "%PDF-1.4\nthis is not a PDF body at all\n%%EOF\n", 'application/pdf', 'broken.pdf');

    expect($protected->status)->toBe('ready')->and($damaged->status)->toBe('ready')
        ->and(fileMeta($company->id, $protected->id))->toMatchArray(['pdf' => 'protected', 'encrypted' => true])
        ->and(fileMeta($company->id, $damaged->id))->toMatchArray(['pdf' => 'unreadable'])
        ->and(fileMeta($company->id, $protected->id))->not->toHaveKey('text_object')
        ->and(app(ObjectStore::class)->get($protected->key.'/text'))->toBeNull();
});

test('the timeout stops a process that never answers: the PDF is "unreadable", in about the limit', function () {
    standInPoppler('slow');
    config(['prodmee.files.pdf.timeout_seconds' => 1]);
    $started = microtime(true);

    $read = app(PdfReader::class)->read(pdfBytes());

    expect($read['meta'])->toMatchArray(['pdf' => 'unreadable'])->and($read['text'])->toBeNull()
        ->and(microtime(true) - $started)->toBeLessThan(5);
});

test('an output over the cap is cut and refused: "too_long", no text kept', function () {
    standInPoppler('chatty');
    config(['prodmee.files.pdf.text_max_bytes' => 1000]);

    $read = app(PdfReader::class)->read(pdfBytes());

    expect($read['meta'])->toMatchArray(['pdf' => 'ok', 'pages' => 1, 'text' => 'too_long'])->and($read['text'])->toBeNull();
});

test('no shell: an argument is one word, never run; the environment holds only PATH and LANG', function () {
    standInPoppler('env');
    $dir = scratchDir();
    try {
        $result = app(PopplerRunner::class)->run('pdfinfo', ['$(touch pwned)', '; touch pwned2', '`touch pwned3`'], $dir, 65_536);

        expect(File::files($dir))->toBe([])
            ->and($result->output)->toContain('ARG:$(touch pwned)')->toContain('ARG:; touch pwned2')->toContain('ARG:`touch pwned3`');
        $variables = array_values(array_filter(explode("\n", $result->output), fn (string $l) => str_contains($l, '=') && ! str_starts_with($l, 'ARG:')));
        $names = array_map(fn (string $l) => strstr($l, '=', true), $variables);
        // The shell running the stand-in adds its own (PWD, SHLVL, _); nothing of the app's.
        expect(array_values(array_diff($names, ['PWD', 'SHLVL', '_', 'OLDPWD'])))->toEqualCanonicalizing(['PATH', 'LANG'])
            ->and(str_contains($result->output, 'APP_KEY') || str_contains($result->output, 'DB_PASSWORD'))->toBeFalse();
    } finally {
        File::deleteDirectory($dir);
    }
});

test('only the three poppler tools can be run', function () {
    app(PopplerRunner::class)->run('sh', ['-c', 'true'], sys_get_temp_dir(), 10);
})->throws(RuntimeException::class);

test('A5 (LEGACY-02, TD-118): a PDF too large to read in time is ready and opens; "too long to read as text"; its pages "cannot be shown", never an empty list', function () {
    $company = makeCompany();
    standInPoppler('large');
    config(['prodmee.files.pdf.timeout_seconds' => 1]);

    $doc = storedDocument($company, pdfBytes(), 'application/pdf', 'huge.pdf');

    expect($doc->ready())->toBeTrue()
        ->and(fileMeta($company->id, $doc->id))->toMatchArray(['pdf' => 'ok', 'pages' => 300, 'text' => 'too_long'])
        ->and(app(ObjectStore::class)->head($doc->key.'/original'))->not->toBeNull();
    $pages = app(DocumentPages::class);
    // The first ask renders (the queue runs at once in tests); pdftoppm is stopped at the limit.
    inCompany($company, fn () => $pages->thumbnails($doc));
    expect(inCompany($company, fn () => $pages->thumbnails($doc)))->toBe(['status' => 'unavailable', 'pages' => []])
        ->and(fileMeta($company->id, $doc->id)['thumbs'] ?? null)->toBe(0);
});
