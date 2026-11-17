<?php

use App\Domain\Platform\Documents\OfficeText;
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

test('a CSV of 60,000 characters is sent whole; 60,001 is skipped; an XLSX is sent as its sheets\' rows', function () {
    $acme = makeCompany();
    $fits = storedDocument($acme, str_repeat('a,b'."\n", 15_000), 'text/csv', 'fits');
    $long = storedDocument($acme, str_repeat('a,b'."\n", 15_000).'x', 'text/csv', 'long');
    $sheet = storedDocument($acme, workbook(['Budget' => [['Item', 'Amount'], ['Cast', 120000], ['Locations', 45000]]]), 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'sheet');

    $s = selection([$fits, $long, $sheet]);
    expect($s['sent'])->toBe(['fits', 'sheet'])
        ->and($s['skipped'])->toBe(['long' => 'too_large'])
        ->and(mb_strlen(is_string($s['blocks'][1]['text'] ?? null) ? $s['blocks'][1]['text'] : ''))->toBe(60_000)
        ->and($s['blocks'][3]['text'] ?? null)->toBe("Sheet: Budget\nItem\tAmount\nCast\t120000\nLocations\t45000");
});

test('C5: every sent document is preceded by "Attached document: <name>"; Keynote and encrypted PDFs are never sent', function () {
    $acme = makeCompany();
    $pdf = storedDocument($acme, pdfBytes(), 'application/pdf', 'deck.pdf');
    $key = storedDocument($acme, keynoteBytes(), 'application/vnd.apple.keynote', 'deck.key');

    $s = selection([$key, factsWith($pdf, ['encrypted' => true, 'originalName' => 'locked.pdf']), $pdf]);
    expect($s['sent'])->toBe(['deck.pdf'])
        ->and($s['skipped'])->toBe(['deck.key' => 'not_readable', 'locked.pdf' => 'not_readable'])
        ->and($s['blocks'][0])->toBe(['type' => 'text', 'text' => 'Attached document: deck.pdf'])
        ->and($s['blocks'][1]['type'] ?? null)->toBe('document')
        ->and(data_get($s['blocks'][1], 'source.data'))->toBe(base64_encode((string) app(Files::class)->documentBytes($pdf)));
});

test('W1: Word, PowerPoint and Excel are sent as text blocks after "Attached document: <name>"', function () {
    $acme = makeCompany();
    $docx = storedDocument($acme, wordDocument(['EXT. BORDER - NIGHT', 'Ana waits.']), OfficeText::DOCX, 'script.docx');
    $pptx = storedDocument($acme, presentation([['The Border'], ['Six parts']]), OfficeText::PPTX, 'deck.pptx');
    $xlsx = storedDocument($acme, workbook(['Top' => [['Cast', 120000]]]), OfficeText::XLSX, 'budget.xlsx');

    $s = selection([$docx, $pptx, $xlsx]);
    expect($s['sent'])->toBe(['script.docx', 'deck.pptx', 'budget.xlsx'])
        ->and($s['blocks'])->toBe([
            ['type' => 'text', 'text' => 'Attached document: script.docx'],
            ['type' => 'text', 'text' => "EXT. BORDER - NIGHT\nAna waits."],
            ['type' => 'text', 'text' => 'Attached document: deck.pptx'],
            ['type' => 'text', 'text' => "Slide 1\nThe Border\n\nSlide 2\nSix parts"],
            ['type' => 'text', 'text' => 'Attached document: budget.xlsx'],
            ['type' => 'text', 'text' => "Sheet: Top\nCast\t120000"],
        ]);
});

test('W1: an Office file over 60,000 characters is skipped, never cut; one that cannot be read is "unreadable" and stays stored; five a turn still holds', function () {
    $acme = makeCompany();
    $fits = storedDocument($acme, wordDocument([str_repeat('a', 60_000)]), OfficeText::DOCX, 'fits.docx');
    $long = storedDocument($acme, wordDocument([str_repeat('a', 60_001)]), OfficeText::DOCX, 'long.docx');
    $bomb = storedDocument($acme, wordDocument([], [], '<?xml version="1.0"?><!DOCTYPE x [<!ENTITY a "aaaa">]><w:document '.W_NS.'/>'), OfficeText::DOCX, 'trap.docx');

    $s = selection([$fits, $long, $bomb]);
    expect($s['sent'])->toBe(['fits.docx'])
        ->and($s['skipped'])->toBe(['long.docx' => 'too_large', 'trap.docx' => 'unreadable'])
        ->and(mb_strlen(is_string($s['blocks'][1]['text'] ?? null) ? $s['blocks'][1]['text'] : ''))->toBe(60_000)
        ->and(app(Files::class)->documentBytes($bomb))->not->toBeNull();

    $six = array_map(fn (int $i) => storedDocument($acme, wordDocument(["Part {$i}"]), OfficeText::DOCX, "part{$i}.docx"), range(1, 6));
    $five = selection($six);
    expect($five['sent'])->toHaveCount(5)
        ->and($five['skipped'])->toBe(['part6.docx' => 'over_turn_budget']);
});
