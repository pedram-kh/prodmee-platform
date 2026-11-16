<?php

use App\Domain\Platform\Services\DocumentFacts;
use App\Domain\Platform\Services\Files;
use App\Domain\Sicala\Services\DocumentBlocks;

/*
| P2-03 C1, C5: what is sent to the model, at each boundary of the budget (24 MB, 100 pages, 5 blocks
| a turn, an image's 7.5 MB and 8,000 px, a text's 60,000 characters). A document over a budget is
| skipped, never cut; the next is tried. Each sent document follows a text naming it as attached.
| Sizes and page counts at the limits are set on the facts (the bytes stay small).
*/

afterEach(fn () => clearStoragePrefixes('company-files/'));

const MB24 = 24 * 1024 * 1024;

/**
 * @param  list<DocumentFacts>  $files
 * @return array{sent: list<string>, skipped: array<string, string>, blocks: list<array<string, mixed>>}
 */
function selection(array $files, int $max = 5): array
{
    $docs = array_map(fn ($f) => ['id' => $f->id, 'title' => (string) $f->originalName, 'file' => $f], $files);
    $s = app(DocumentBlocks::class)->build($docs, $max);
    $names = [];
    foreach ($files as $f) {
        $names[$f->id] = (string) $f->originalName;
    }
    $skipped = [];
    foreach ($s->skipped as $k) {
        $skipped[$k['name']] = $k['reason'];
    }

    return ['sent' => array_map(fn (string $id) => $names[$id], $s->sent), 'skipped' => $skipped, 'blocks' => $s->blocks];
}

test('24 MB in total is sent; one byte more is skipped; a smaller document after a skipped one still fits', function () {
    $acme = makeCompany();
    $pdf = storedDocument($acme, pdfBytes(), 'application/pdf', 'a');

    $exact = selection([factsWith($pdf, ['sizeBytes' => MB24, 'originalName' => 'exact'])]);
    $over = selection([factsWith($pdf, ['sizeBytes' => MB24 + 1, 'originalName' => 'over'])]);
    $then = selection([
        factsWith($pdf, ['sizeBytes' => MB24 - 10, 'originalName' => 'big']),
        factsWith($pdf, ['sizeBytes' => 11, 'originalName' => 'eleven']),
        factsWith($pdf, ['sizeBytes' => 10, 'originalName' => 'ten']),
    ]);

    expect($exact['sent'])->toBe(['exact'])
        ->and($over['skipped'])->toBe(['over' => 'over_turn_budget'])
        ->and($then['sent'])->toBe(['big', 'ten'])
        ->and($then['skipped'])->toBe(['eleven' => 'over_turn_budget']);
});

test('100 PDF pages are sent, 101 are not; an unknown page count takes the whole budget', function () {
    $pdf = storedDocument(makeCompany(), pdfBytes(), 'application/pdf');

    expect(selection([factsWith($pdf, ['pages' => 100, 'originalName' => 'hundred'])])['sent'])->toBe(['hundred'])
        ->and(selection([factsWith($pdf, ['pages' => 101, 'originalName' => 'more'])])['skipped'])->toBe(['more' => 'too_many_pages'])
        ->and(selection([
            factsWith($pdf, ['pages' => null, 'originalName' => 'unknown']),
            factsWith($pdf, ['pages' => 1, 'originalName' => 'one']),
        ]))->toMatchArray(['sent' => ['unknown'], 'skipped' => ['one' => 'over_turn_budget']]);
});

test('an image of 8,000 px and 7.5 MB is sent; one more pixel or byte is not', function () {
    $png = storedDocument(makeCompany(), (string) file_get_contents(base_path('tests/Fixtures/images/logo.png')), 'image/png');

    expect(selection([factsWith($png, ['width' => 8000, 'sizeBytes' => 7_864_320, 'originalName' => 'edge'])])['sent'])->toBe(['edge'])
        ->and(selection([factsWith($png, ['width' => 8001, 'originalName' => 'wide'])])['skipped'])->toBe(['wide' => 'too_large'])
        ->and(selection([factsWith($png, ['sizeBytes' => 7_864_321, 'originalName' => 'heavy'])])['skipped'])->toBe(['heavy' => 'too_large']);
});

test('five documents a turn: the sixth is dropped; three for auto-fill', function () {
    $pdf = storedDocument(makeCompany(), pdfBytes(), 'application/pdf');
    $six = array_map(fn (int $i) => factsWith($pdf, ['originalName' => "d$i"]), range(1, 6));

    expect(selection($six)['sent'])->toBe(['d1', 'd2', 'd3', 'd4', 'd5'])
        ->and(selection($six)['skipped'])->toBe(['d6' => 'over_turn_budget'])
        ->and(selection($six, 3)['sent'])->toBe(['d1', 'd2', 'd3']);
});

test('a CSV of 60,000 characters is sent whole; 60,001 is skipped; an XLSX is sent as its first sheet\'s rows', function () {
    $acme = makeCompany();
    $fits = storedDocument($acme, str_repeat('a,b'."\n", 15_000), 'text/csv', 'fits');
    $long = storedDocument($acme, str_repeat('a,b'."\n", 15_000).'x', 'text/csv', 'long');
    $sheet = storedDocument($acme, xlsxWithCells(), 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'sheet');

    $s = selection([$fits, $long, $sheet]);
    expect($s['sent'])->toBe(['fits', 'sheet'])
        ->and($s['skipped'])->toBe(['long' => 'too_large'])
        ->and(mb_strlen(is_string($s['blocks'][1]['text'] ?? null) ? $s['blocks'][1]['text'] : ''))->toBe(60_000)
        ->and($s['blocks'][3]['text'] ?? null)->toBe("Item\tAmount\nCast\t120000\nLocations\t45000");
});

test('C5: every sent document is preceded by "Attached document: <name>"; Word files, presentations and encrypted PDFs are never sent', function () {
    $acme = makeCompany();
    $pdf = storedDocument($acme, pdfBytes(), 'application/pdf', 'deck.pdf');
    $docx = storedDocument($acme, docxBytes(), 'application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'script.docx');

    $s = selection([$docx, factsWith($pdf, ['encrypted' => true, 'originalName' => 'locked.pdf']), $pdf]);
    expect($s['sent'])->toBe(['deck.pdf'])
        ->and($s['skipped'])->toBe(['script.docx' => 'not_readable', 'locked.pdf' => 'not_readable'])
        ->and($s['blocks'][0])->toBe(['type' => 'text', 'text' => 'Attached document: deck.pdf'])
        ->and($s['blocks'][1]['type'] ?? null)->toBe('document')
        ->and(data_get($s['blocks'][1], 'source.data'))->toBe(base64_encode((string) app(Files::class)->documentBytes($pdf)));
});
