<?php

use App\Domain\Platform\Documents\OfficeText;

/*
| P2-03 walk fix W1 (ruling R1): Word, PowerPoint and Excel files read as text for Sícala and
| auto-fill. Only the text parts are opened; every limit stops the reader and the file reads as
| "could not be read" (null). Fixtures are crafted here: real namespaces, deflated parts, and the
| hostile cases (a compression bomb, XXE, billion laughs, deep nesting, malformed XML).
*/

const DOCX_T = OfficeText::DOCX;
const PPTX_T = OfficeText::PPTX;
const XLSX_T = OfficeText::XLSX;

test('a Word file: the body\'s paragraphs, tabs and breaks; headers, comments, images, macros and links are never opened', function () {
    $body = '<?xml version="1.0"?><w:document '.W_NS.'><w:body>'
        .'<w:p><w:r><w:t>INT. COURTROOM</w:t></w:r></w:p>'
        .'<w:p><w:r><w:t xml:space="preserve">Ana </w:t></w:r><w:r><w:t>speaks.</w:t><w:tab/><w:t>(beat)</w:t><w:br/><w:t>Silence.</w:t></w:r></w:p>'
        .'<w:p><w:r><w:drawing><a:graphic '.A_NS.'><a:t>not a w:t</a:t></a:graphic></w:drawing></w:r></w:p>'
        .'</w:body></w:document>';
    $docx = wordDocument([], [
        'word/header1.xml' => '<w:hdr '.W_NS.'><w:p><w:r><w:t>HEADER TEXT</w:t></w:r></w:p></w:hdr>',
        'word/comments.xml' => '<w:comments '.W_NS.'><w:comment><w:p><w:r><w:t>SECRET COMMENT</w:t></w:r></w:p></w:comment></w:comments>',
        'word/media/image1.png' => (string) file_get_contents(base_path('tests/Fixtures/images/logo.png')),
        'word/vbaProject.bin' => 'macro',
        'word/_rels/document.xml.rels' => '<Relationships '.RELS_NS.'><Relationship Id="rId1" Target="https://example.test/evil" TargetMode="External" Type="hyperlink"/></Relationships>',
    ], $body);

    expect(OfficeText::extract(DOCX_T, $docx, 60_000)?->text)->toBe("INT. COURTROOM\nAna speaks.\t(beat)\nSilence.");
});

test('a presentation: every slide in the presentation\'s order (not the file names\'), each named; external links ignored', function () {
    $pptx = presentation([['The Border', 'A series in six parts'], ['Characters'], ['Budget: 2.4 M']], [
        'ppt/media/image1.png' => 'png',
        'ppt/notesSlides/notesSlide1.xml' => '<p:notes '.P_NS.' '.A_NS.'><a:p><a:r><a:t>SPEAKER NOTE</a:t></a:r></a:p></p:notes>',
    ]);

    expect(OfficeText::extract(PPTX_T, $pptx, 60_000)?->text)->toBe("Slide 1\nThe Border\nA series in six parts\n\nSlide 2\nCharacters\n\nSlide 3\nBudget: 2.4 M");
});

test('a workbook: every sheet in order, named, its rows tab-separated through the shared strings', function () {
    $xlsx = workbook([
        'Above the line' => [['Item', 'Amount'], ['Cast', 120000], ['Director', 80000]],
        'Below the line' => [['Locations', 45000]],
    ], ['xl/externalLinks/externalLink1.xml' => '<externalLink '.S_NS.'>EXTERNAL</externalLink>']);

    expect(OfficeText::extract(XLSX_T, $xlsx, 60_000)?->text)->toBe("Sheet: Above the line\nItem\tAmount\nCast\t120000\nDirector\t80000\n\nSheet: Below the line\nLocations\t45000");
});

test('X4: only the first characters up to the cap are kept; the rest is counted, so the caller can say "the first N of M"', function () {
    // 1,000 paragraphs of 100 characters, each followed by a break: 100,999 characters once the last
    // break is trimmed, as the text sent is; the cap falls inside a word.
    $long = OfficeText::extract(DOCX_T, wordDocument(array_fill(0, 1_000, str_repeat('x', 100))), 60_000);
    $short = OfficeText::extract(DOCX_T, wordDocument(array_fill(0, 600, str_repeat('x', 99))), 60_000);
    // Exactly the cap, then only a closing paragraph break: nothing is left out.
    $exact = OfficeText::extract(DOCX_T, wordDocument([str_repeat('y', 60_000)]), 60_000);

    expect($long?->chars())->toBe(60_000)
        ->and($long?->totalChars)->toBe(100_999)
        ->and($long?->cut())->toBeTrue()
        ->and($short?->chars())->toBe(59_999)
        ->and($short?->cut())->toBeFalse()
        ->and($exact?->chars())->toBe(60_000)
        ->and($exact?->cut())->toBeFalse();
});

test('a compression bomb is refused at the per-part cap, and many parts at the total cap', function () {
    // One part of about 190 KB (5,000 short paragraphs) deflates to a few kilobytes: over a 100 KB
    // part cap it is refused, even with the total cap far away.
    config(['prodmee.files.office_text.part_max_bytes' => 100_000, 'prodmee.files.office_text.total_max_bytes' => 10_000_000]);
    $bomb = wordDocument([], [], '<?xml version="1.0"?><w:document '.W_NS.'><w:body>'.str_repeat('<w:p><w:r><w:t>aaaa</w:t></w:r></w:p>', 5_000).'</w:body></w:document>');
    expect(strlen($bomb))->toBeLessThan(5_000)
        ->and(OfficeText::extract(DOCX_T, $bomb, 1_000_000))->toBeNull();

    config(['prodmee.files.office_text.total_max_bytes' => 250_000]);

    $sheet = array_fill(0, 2_000, ['Line', 1]); // 94,000 bytes a sheet once inflated: two fit in 250,000, three do not
    expect(OfficeText::extract(XLSX_T, workbook(['A' => $sheet, 'B' => $sheet]), 1_000_000))->not->toBeNull()
        ->and(OfficeText::extract(XLSX_T, workbook(['A' => $sheet, 'B' => $sheet, 'C' => $sheet]), 1_000_000))->toBeNull();
});

test('a part whose header understates its size is refused (it does not inflate to the size it declares)', function () {
    $docx = wordDocument(['A line of text that is long enough to matter.']);
    // Patch the central directory's uncompressed size of word/document.xml to 10 bytes.
    $central = strrpos($docx, "PK\x01\x02");
    $name = 'word/document.xml';
    $at = strpos($docx, "PK\x01\x02", (int) strpos($docx, "PK\x01\x02"));
    while ($at !== false && substr($docx, $at + 46, strlen($name)) !== $name) {
        $at = strpos($docx, "PK\x01\x02", $at + 4);
    }
    expect($at)->not->toBeFalse()->and($central)->not->toBeFalse();
    $lying = substr_replace($docx, pack('V', 10), (int) $at + 24, 4);

    expect(OfficeText::extract(DOCX_T, $lying, 60_000))->toBeNull();
});

test('XXE and billion laughs: a part carrying a DTD is refused; nothing is fetched or expanded', function () {
    $xxe = '<?xml version="1.0"?><!DOCTYPE w:document [<!ENTITY x SYSTEM "file:///etc/passwd">]><w:document '.W_NS.'><w:body><w:p><w:r><w:t>&x;</w:t></w:r></w:p></w:body></w:document>';
    $laughs = '<?xml version="1.0"?><!DOCTYPE lolz [<!ENTITY lol "lol"><!ENTITY lol2 "&lol;&lol;&lol;&lol;&lol;&lol;&lol;&lol;&lol;&lol;"><!ENTITY lol3 "&lol2;&lol2;&lol2;&lol2;&lol2;&lol2;&lol2;&lol2;&lol2;&lol2;">]><w:document '.W_NS.'><w:body><w:p><w:r><w:t>&lol3;</w:t></w:r></w:p></w:body></w:document>';
    $external = '<?xml version="1.0"?><!doctype w:document SYSTEM "http://example.test/evil.dtd"><w:document '.W_NS.'/>';

    expect(OfficeText::extract(DOCX_T, wordDocument([], [], $xxe), 60_000))->toBeNull()
        ->and(OfficeText::extract(DOCX_T, wordDocument([], [], $laughs), 60_000))->toBeNull()
        ->and(OfficeText::extract(DOCX_T, wordDocument([], [], $external), 60_000))->toBeNull()
        ->and(OfficeText::extract(XLSX_T, workbook(['A' => [['x']]], []), 60_000))->not->toBeNull();
});

test('XML nested deeper than 64 levels, malformed XML and too many sheets are refused; 60 levels are read', function () {
    $nested = fn (int $depth) => '<?xml version="1.0"?><w:document '.W_NS.'><w:body><w:p>'.str_repeat('<w:r>', $depth).'<w:t>deep</w:t>'.str_repeat('</w:r>', $depth).'</w:p></w:body></w:document>';
    expect(OfficeText::extract(DOCX_T, wordDocument([], [], $nested(60)), 60_000)?->text)->toBe('deep')
        ->and(OfficeText::extract(DOCX_T, wordDocument([], [], $nested(70)), 60_000))->toBeNull()
        ->and(OfficeText::extract(DOCX_T, wordDocument([], [], '<w:document '.W_NS.'><w:body><w:p>'), 60_000))->toBeNull();

    config(['prodmee.files.office_text.max_parts' => 2]);
    expect(OfficeText::extract(XLSX_T, workbook(['A' => [['a']], 'B' => [['b']]]), 60_000))->not->toBeNull()
        ->and(OfficeText::extract(XLSX_T, workbook(['A' => [['a']], 'B' => [['b']], 'C' => [['c']]]), 60_000))->toBeNull();
});

test('a file over the time limit is refused', function () {
    config(['prodmee.files.office_text.max_milliseconds' => 0]);

    expect(OfficeText::extract(DOCX_T, wordDocument(['Anything']), 60_000))->toBeNull();
});

test('Keynote and any other type are not read; a Word file with no text part could not be read', function () {
    expect(OfficeText::reads('application/vnd.apple.keynote'))->toBeFalse()
        ->and(OfficeText::extract('application/vnd.apple.keynote', keynoteBytes(), 60_000))->toBeNull()
        ->and(OfficeText::extract(DOCX_T, zipBytes(['[Content_Types].xml' => '<Types/>']), 60_000))->toBeNull();
});
