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
| P2-06: PDFs here are decks (the Pitch deck), so they keep the page route these budgets are for;
| a PDF read as text is PdfRoutesTest's. The text caps are 400,000 a document, 500,000 a turn.
*/

afterEach(fn () => clearStoragePrefixes('company-files/'));

const MB24 = 24 * 1024 * 1024;

/**
 * @param  list<DocumentFacts>  $files
 * @return array{sent: list<string>, skipped: array<string, string>, blocks: list<array<string, mixed>>, cut: array<string, array{int, int}>, pages: array<string, array{int, int}>}
 */
function selection(array $files, int $max = 5): array
{
    $docs = array_map(fn ($f) => ['id' => $f->id, 'title' => (string) $f->originalName, 'file' => $f, 'collection' => 'pitch_deck'], $files);
    $s = app(DocumentBlocks::class)->build($docs, $max);
    $names = [];
    foreach ($files as $f) {
        $names[$f->id] = (string) $f->originalName;
    }
    $skipped = [];
    $pages = [];
    foreach ($s->skipped as $k) {
        $skipped[$k['name']] = $k['reason'];
        if (isset($k['pages'], $k['limit'])) {
            $pages[$k['name']] = [$k['pages'], $k['limit']];
        }
    }
    $cut = [];
    foreach ($s->cut as $c) {
        $cut[$c['name']] = [$c['sent'], $c['total']];
    }

    return ['sent' => array_map(fn (string $id) => $names[$id], $s->sent), 'skipped' => $skipped, 'blocks' => $s->blocks, 'cut' => $cut, 'pages' => $pages];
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

test('X5: 120 PDF pages are sent, 121 are not and say so (pages and the limit); an unknown page count takes the whole budget', function () {
    $pdf = storedDocument(makeCompany(), pdfBytes(), 'application/pdf');
    $more = selection([factsWith($pdf, ['pages' => 121, 'originalName' => 'more'])]);

    expect(selection([factsWith($pdf, ['pages' => 120, 'originalName' => 'feature'])])['sent'])->toBe(['feature'])
        ->and($more['skipped'])->toBe(['more' => 'too_many_pages'])
        ->and($more['pages'])->toBe(['more' => [121, 120]])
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

test('five documents a turn: the sixth is "over_block_limit", not a size reason (X2); three for auto-fill', function () {
    $pdf = storedDocument(makeCompany(), pdfBytes(), 'application/pdf');
    $six = array_map(fn (int $i) => factsWith($pdf, ['originalName' => "d$i"]), range(1, 6));

    expect(selection($six)['sent'])->toBe(['d1', 'd2', 'd3', 'd4', 'd5'])
        ->and(selection($six)['skipped'])->toBe(['d6' => 'over_block_limit'])
        ->and(selection($six, 3)['sent'])->toBe(['d1', 'd2', 'd3'])
        ->and(selection($six, 3)['skipped'])->toBe(['d4' => 'over_block_limit', 'd5' => 'over_block_limit', 'd6' => 'over_block_limit']);
});

test('X4: a CSV of 400,000 characters is sent whole; a longer one is sent cut, after a line saying so ("the first N of M"); an XLSX is sent as its sheets\' rows', function () {
    $acme = makeCompany();
    $fits = storedDocument($acme, str_repeat('a,b'."\n", 100_000), 'text/csv', 'fits');
    $long = storedDocument($acme, str_repeat('a,b'."\n", 100_000).'x', 'text/csv', 'long');
    $sheet = storedDocument($acme, workbook(['Budget' => [['Item', 'Amount'], ['Cast', 120000], ['Locations', 45000]]]), 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'sheet');

    $one = selection([$fits, $sheet]);
    $cut = selection([$long]);
    $text = is_string($cut['blocks'][1]['text'] ?? null) ? $cut['blocks'][1]['text'] : '';
    expect($one['sent'])->toBe(['fits', 'sheet'])
        ->and(mb_strlen(is_string($one['blocks'][1]['text'] ?? null) ? $one['blocks'][1]['text'] : ''))->toBe(400_000)
        ->and($one['cut'])->toBe([])
        ->and($one['blocks'][3]['text'] ?? null)->toBe("Sheet: Budget\nItem\tAmount\nCast\t120000\nLocations\t45000")
        ->and($cut['sent'])->toBe(['long'])
        ->and($cut['cut'])->toBe(['long' => [400_000, 400_001]])
        ->and($text)->toStartWith('[Only the first 400,000 characters of 400,001 are attached')
        ->and($text)->toEndWith(str_repeat('a,b'."\n", 2))
        ->and(mb_strlen($text))->toBeLessThan(400_300);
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

test('X4: a Word file over 400,000 characters is sent cut; the turn holds 500,000 characters of text in all; one that cannot be read is "unreadable" and stays stored; five a turn still holds', function () {
    $acme = makeCompany();
    $script = storedDocument($acme, wordDocument([str_repeat('a', 300_000), str_repeat('b', 110_000)]), OfficeText::DOCX, 'feature.docx');
    $second = storedDocument($acme, wordDocument([str_repeat('c', 100_000)]), OfficeText::DOCX, 'second.docx');
    $third = storedDocument($acme, wordDocument(['One more line.']), OfficeText::DOCX, 'third.docx');
    $bomb = storedDocument($acme, wordDocument([], [], '<?xml version="1.0"?><!DOCTYPE x [<!ENTITY a "aaaa">]><w:document '.W_NS.'/>'), OfficeText::DOCX, 'trap.docx');

    $s = selection([$script, $second, $third, $bomb]);
    expect($s['sent'])->toBe(['feature.docx', 'second.docx'])
        ->and($s['cut'])->toBe(['feature.docx' => [400_000, 410_001]])
        ->and($s['skipped'])->toBe(['third.docx' => 'over_turn_budget', 'trap.docx' => 'unreadable'])
        ->and(app(Files::class)->documentBytes($bomb))->not->toBeNull();

    $six = array_map(fn (int $i) => storedDocument($acme, wordDocument(["Part {$i}"]), OfficeText::DOCX, "part{$i}.docx"), range(1, 6));
    $five = selection($six);
    expect($five['sent'])->toHaveCount(5)
        ->and($five['skipped'])->toBe(['part6.docx' => 'over_block_limit']);
});
