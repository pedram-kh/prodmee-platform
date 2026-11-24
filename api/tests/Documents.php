<?php

use App\Domain\Platform\Services\DocumentFacts;
use App\Domain\Platform\Services\Files;
use App\Domain\Slate\Models\Project;
use App\Domain\Tenancy\Models\Company;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;

/*
| Test builders for P2-03 documents: real, small files of every accepted type, and crafted ZIP
| archives for each refusal of the plain-PHP ZIP reader (C7). Built here, not stored as binary blobs.
*/

/**
 * A ZIP archive of stored (uncompressed) entries, or deflated ones with $deflate. $broken crafts one
 * defect: encrypt | multidisk | zip64 | zip64locator | badoffset | count | localname | trailing |
 * traversal.
 *
 * @param  array<string, string>  $entries
 */
function zipBytes(array $entries, ?string $broken = null, bool $deflate = false): string
{
    $local = '';
    $central = '';
    $count = 0;
    foreach ($entries as $name => $content) {
        if ($broken === 'traversal' && $count === 0) {
            $name = '../'.$name;
        }
        $flags = $broken === 'encrypt' ? 0x0001 : 0;
        $crc = crc32($content);
        $size = strlen($content);
        $data = $deflate ? (string) gzdeflate($content, 9) : $content;
        $method = $deflate ? 8 : 0;
        $offset = strlen($local);
        $localName = $broken === 'localname' && $count === 0 ? 'x'.substr($name, 1) : $name;
        $local .= pack('VvvvvvVVVvv', 0x04034B50, 20, $flags, $method, 0, 0, $crc, strlen($data), $size, strlen($localName), 0).$localName.$data;
        $central .= pack('VvvvvvvVVVvvvvvVV', 0x02014B50, 20, 20, $flags, $method, 0, 0, $crc, strlen($data), $size, strlen($name), 0, 0, 0, 0, 0, $offset).$name;
        $count++;
    }
    $cdOffset = strlen($local) + ($broken === 'badoffset' ? 1 : 0);
    $disk = $broken === 'multidisk' ? 1 : 0;
    $entries = $broken === 'zip64' ? 0xFFFF : $count + ($broken === 'count' ? 1 : 0);
    $locator = $broken === 'zip64locator' ? pack('VVPV', 0x07064B50, 0, 0, 1) : '';
    $end = pack('VvvvvVVv', 0x06054B50, $disk, $disk, $entries, $entries, strlen($central), $cdOffset, 0);

    return $local.$central.$locator.$end.($broken === 'trailing' ? 'extra' : '');
}

function docxBytes(?string $broken = null, bool $macros = false): string
{
    $parts = ['[Content_Types].xml' => '<?xml version="1.0"?><Types/>', 'word/document.xml' => '<w:document/>'];
    if ($macros) {
        $parts['word/vbaProject.bin'] = 'macro';
    }

    return zipBytes($parts, $broken);
}

function xlsxBytes(): string
{
    return zipBytes(['[Content_Types].xml' => '<?xml version="1.0"?><Types/>', 'xl/workbook.xml' => '<workbook/>']);
}

function pptxBytes(): string
{
    return zipBytes(['[Content_Types].xml' => '<?xml version="1.0"?><Types/>', 'ppt/presentation.xml' => '<p:presentation/>']);
}

function keynoteBytes(): string
{
    return zipBytes(['Index/Document.iwa' => 'iwa', 'Metadata/Properties.plist' => 'plist']);
}

/** A valid PDF with $pages pages of text, with a correct cross-reference table. */
function pdfBytes(int $pages = 1, string $text = 'A co-production'): string
{
    $objects = [];
    $kids = [];
    $objects[1] = '<< /Type /Catalog /Pages 2 0 R >>';
    for ($i = 0; $i < $pages; $i++) {
        $page = 3 + $i * 2;
        $kids[] = $page.' 0 R';
        // Lines of at most 40 characters at 18 pt, so every word is on the page (P2-06 live-ai run 2,
        // L1: one 93-character line ran off the page and was read only up to "Tijuana fo").
        $lines = array_map(fn (string $l) => '('.$l.') Tj', explode("\n", wordwrap($text.' '.($i + 1), 40, "\n", true)));
        $stream = 'BT /F1 18 Tf 22 TL 72 720 Td '.implode(' T* ', $lines).' ET';
        $objects[$page] = '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 612 792] /Contents '.($page + 1).' 0 R /Resources << /Font << /F1 << /Type /Font /Subtype /Type1 /BaseFont /Helvetica >> >> >> >>';
        $objects[$page + 1] = '<< /Length '.strlen($stream)." >>\nstream\n".$stream."\nendstream";
    }
    $objects[2] = '<< /Type /Pages /Kids ['.implode(' ', $kids).'] /Count '.$pages.' >>';
    ksort($objects);
    $pdf = "%PDF-1.4\n";
    $offsets = [];
    foreach ($objects as $n => $body) {
        $offsets[$n] = strlen($pdf);
        $pdf .= $n." 0 obj\n".$body."\nendobj\n";
    }
    $xref = strlen($pdf);
    $pdf .= "xref\n0 ".(count($objects) + 1)."\n0000000000 65535 f \n";
    foreach ($offsets as $offset) {
        $pdf .= sprintf("%010d 00000 n \n", $offset);
    }

    return $pdf.'trailer << /Size '.(count($objects) + 1)." /Root 1 0 R >>\nstartxref\n".$xref."\n%%EOF\n";
}

/**
 * P2-06 C-S3: a PDF whose pages each carry $text, or nothing but a drawn rectangle when $text is
 * null (a "scanned" page: no text layer). $texts gives one entry per page.
 *
 * @param  list<string|null>  $texts
 */
function pdfWithPages(array $texts): string
{
    $objects = [1 => '<< /Type /Catalog /Pages 2 0 R >>'];
    $kids = [];
    foreach ($texts as $i => $text) {
        $page = 3 + $i * 2;
        $kids[] = $page.' 0 R';
        // Lines of 80 characters, so every word is on the page (pdftotext keeps only what is).
        $lines = $text === null ? [] : array_map(fn (string $l) => '('.$l.') Tj T*', str_split($text, 80));
        $stream = $text === null ? '0.5 g 72 72 468 648 re f' : 'BT /F1 9 Tf 11 TL 36 740 Td '.implode(' ', $lines).' ET';
        $objects[$page] = '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 612 792] /Contents '.($page + 1).' 0 R /Resources << /Font << /F1 << /Type /Font /Subtype /Type1 /BaseFont /Helvetica >> >> >> >>';
        $objects[$page + 1] = '<< /Length '.strlen($stream)." >>\nstream\n".$stream."\nendstream";
    }
    $objects[2] = '<< /Type /Pages /Kids ['.implode(' ', $kids).'] /Count '.count($texts).' >>';
    ksort($objects);
    $pdf = "%PDF-1.4\n";
    $offsets = [];
    foreach ($objects as $n => $body) {
        $offsets[$n] = strlen($pdf);
        $pdf .= $n." 0 obj\n".$body."\nendobj\n";
    }
    $xref = strlen($pdf);
    $pdf .= "xref\n0 ".(count($objects) + 1)."\n0000000000 65535 f \n";
    foreach ($offsets as $offset) {
        $pdf .= sprintf("%010d 00000 n \n", $offset);
    }

    return $pdf.'trailer << /Size '.(count($objects) + 1)." /Root 1 0 R >>\nstartxref\n".$xref."\n%%EOF\n";
}

/** P2-06 (the live transcription test): a PDF of $pages pages, each the JPEG drawn full page, no text layer. */
function scannedPdfFromJpeg(string $jpeg, int $pages): string
{
    [$w, $h] = getimagesizefromstring($jpeg) ?: [800, 1000];
    $objects = [1 => '<< /Type /Catalog /Pages 2 0 R >>', 3 => '<< /Type /XObject /Subtype /Image /Width '.$w.' /Height '.$h.' /ColorSpace /DeviceRGB /BitsPerComponent 8 /Filter /DCTDecode /Length '.strlen($jpeg)." >>\nstream\n".$jpeg."\nendstream"];
    $kids = [];
    for ($i = 0; $i < $pages; $i++) {
        $page = 4 + $i * 2;
        $kids[] = $page.' 0 R';
        $draw = 'q 612 0 0 792 0 0 cm /Im1 Do Q';
        $objects[$page] = '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 612 792] /Contents '.($page + 1).' 0 R /Resources << /XObject << /Im1 3 0 R >> >> >>';
        $objects[$page + 1] = '<< /Length '.strlen($draw)." >>\nstream\n".$draw."\nendstream";
    }
    $objects[2] = '<< /Type /Pages /Kids ['.implode(' ', $kids).'] /Count '.$pages.' >>';
    ksort($objects);
    $pdf = "%PDF-1.4\n";
    $offsets = [];
    foreach ($objects as $n => $body) {
        $offsets[$n] = strlen($pdf);
        $pdf .= $n." 0 obj\n".$body."\nendobj\n";
    }
    $xref = strlen($pdf);
    $pdf .= "xref\n0 ".(count($objects) + 1)."\n0000000000 65535 f \n";
    foreach ($offsets as $offset) {
        $pdf .= sprintf("%010d 00000 n \n", $offset);
    }

    return $pdf.'trailer << /Size '.(count($objects) + 1)." /Root 1 0 R >>\nstartxref\n".$xref."\n%%EOF\n";
}

/** A page of text long enough to count as text (P2-06: at least 200 non-space characters). */
function pageText(int $n): string
{
    return 'Page '.$n.' '.str_repeat('The keeper climbs the stairs at dusk. ', 8);
}

/**
 * P2-06 C-S3: a PDF 1.5 whose page objects sit in a compressed object stream with a
 * cross-reference stream, as many writers save them. P2-03's regex finds no page in it.
 */
function objectStreamPdf(int $pages): string
{
    $objstm = 3 + 2 * $pages;
    $xrefNo = $objstm + 1;
    $plain = [1 => '<< /Type /Catalog /Pages 2 0 R >>'];
    $kids = [];
    $inStream = [];
    for ($i = 1; $i <= $pages; $i++) {
        $kids[] = (2 + $i).' 0 R';
        $inStream[2 + $i] = '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 612 792] /Contents '.(2 + $pages + $i).' 0 R /Resources << /Font << /F1 << /Type /Font /Subtype /Type1 /BaseFont /Helvetica >> >> >> >>';
        $content = 'BT /F1 12 Tf 72 720 Td (Object stream page '.$i.') Tj ET';
        $plain[2 + $pages + $i] = '<< /Length '.strlen($content)." >>\nstream\n".$content."\nendstream";
    }
    $plain[2] = '<< /Type /Pages /Kids ['.implode(' ', $kids).'] /Count '.$pages.' >>';
    $header = '';
    $data = '';
    foreach ($inStream as $n => $body) {
        $header .= $n.' '.strlen($data).' ';
        $data .= $body."\n";
    }
    $packed = (string) gzcompress($header.$data);
    $plain[$objstm] = '<< /Type /ObjStm /N '.$pages.' /First '.strlen($header).' /Filter /FlateDecode /Length '.strlen($packed)." >>\nstream\n".$packed."\nendstream";
    ksort($plain);

    $pdf = "%PDF-1.5\n";
    $offsets = [];
    foreach ($plain as $n => $body) {
        $offsets[$n] = strlen($pdf);
        $pdf .= $n." 0 obj\n".$body."\nendobj\n";
    }
    $xrefAt = strlen($pdf);
    $rows = chr(0).pack('N', 0).pack('n', 65535);
    $index = 0;
    for ($n = 1; $n <= $xrefNo; $n++) {
        $rows .= match (true) {
            $n === $xrefNo => chr(1).pack('N', $xrefAt).pack('n', 0),
            isset($inStream[$n]) => chr(2).pack('N', $objstm).pack('n', $index++),
            default => chr(1).pack('N', $offsets[$n]).pack('n', 0),
        };
    }
    $pdf .= $xrefNo." 0 obj\n<< /Type /XRef /Size ".($xrefNo + 1).' /W [1 4 2] /Root 1 0 R /Length '.strlen($rows)." >>\nstream\n".$rows."\nendstream\nendobj\n";

    return $pdf."startxref\n".$xrefAt."\n%%EOF\n";
}

/**
 * A ready project document in $company's storage, uploaded through Platform's Files (P2-03).
 */
function storedDocument(Company $company, string $bytes, string $type, string $name = 'document'): DocumentFacts
{
    $user = memberOf($company, 'owner');

    return inCompany($company, function () use ($bytes, $type, $user, $name) {
        $files = app(Files::class);
        $ticket = $files->requestUpload('project_document', $type, strlen($bytes), $user->id, $name);
        expect(postUploadForm($ticket->url, $ticket->fields, $bytes, $type))->toBe(204);
        $files->confirmUpload('project_document', $ticket->id, $user->id);

        return $files->documents('project_document', [$ticket->id])[$ticket->id];
    });
}

/**
 * The same document with some facts changed (C1 boundary tests: a size or a page count at the limit).
 *
 * @param  array<string, mixed>  $changes
 */
function factsWith(DocumentFacts $facts, array $changes): DocumentFacts
{
    $values = get_object_vars($facts);
    // A copy is another document (its own id); the bytes stay the original's (same key).
    $changes += ['id' => (string) Str::uuid7()];

    /** @phpstan-ignore-next-line argument.type (named arguments from an array) */
    return new DocumentFacts(...array_merge($values, $changes));
}

/**
 * Upload $bytes into a collection of $project as $user (in $company) through the routes.
 *
 * @param  array<string, string>  $headers
 * @return TestResponse<Response>
 */
function uploadTo(Project $project, array $headers, string $collection, string $bytes, string $type = 'application/pdf', string $name = 'Guión.pdf', ?string $label = null): TestResponse
{
    $ticket = Pest\Laravel\postJson("/api/v1/projects/{$project->id}/documents/uploads", ['collection' => $collection, 'contentType' => $type, 'sizeBytes' => strlen($bytes), 'name' => $name], $headers);
    if ($ticket->status() !== 201) {
        return $ticket;
    }
    /** @var array<string, string> $fields */
    $fields = $ticket->json('data.fields');
    expect(postUploadForm(jsonString($ticket, 'data.url'), $fields, $bytes, $type))->toBe(204);
    app('auth')->forgetGuards();

    return Pest\Laravel\postJson("/api/v1/projects/{$project->id}/documents/uploads/".jsonString($ticket, 'data.id').'/confirm', ['collection' => $collection, 'label' => $label], $headers);
}

/*
| Office files read as text (P2-03 walk fix W1): the parts as Word, PowerPoint and Excel write them,
| with their namespaces, deflated. $extra adds parts (images, macros, comments, external links) that
| the reader must never open.
*/

const W_NS = 'xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"';
const R_NS = 'xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"';
const A_NS = 'xmlns:a="http://schemas.openxmlformats.org/drawingml/2006/main"';
const P_NS = 'xmlns:p="http://schemas.openxmlformats.org/presentationml/2006/main"';
const S_NS = 'xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"';
const RELS_NS = 'xmlns="http://schemas.openxmlformats.org/package/2006/relationships"';

/**
 * @param  list<string>  $paragraphs
 * @param  array<string, string>  $extra
 */
function wordDocument(array $paragraphs, array $extra = [], ?string $body = null): string
{
    $xml = $body ?? '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><w:document '.W_NS.' '.R_NS.'><w:body>'
        .implode('', array_map(fn (string $p) => '<w:p><w:r><w:t xml:space="preserve">'.htmlspecialchars($p, ENT_XML1).'</w:t></w:r></w:p>', $paragraphs))
        .'</w:body></w:document>';

    return zipBytes(['[Content_Types].xml' => '<?xml version="1.0"?><Types/>', 'word/document.xml' => $xml] + $extra, deflate: true);
}

/**
 * Slides given in the presentation's order; the parts are numbered in reverse, so the order must come
 * from presentation.xml and its relationships, not the file names.
 *
 * @param  list<list<string>>  $slides  each slide's paragraphs
 * @param  array<string, string>  $extra
 */
function presentation(array $slides, array $extra = []): string
{
    $parts = ['[Content_Types].xml' => '<?xml version="1.0"?><Types/>'];
    $ids = '';
    $rels = '';
    $count = count($slides);
    foreach ($slides as $i => $paragraphs) {
        $file = 'slide'.($count - $i).'.xml';
        $ids .= '<p:sldId id="'.(256 + $i).'" r:id="rId'.($i + 10).'"/>';
        $rels .= '<Relationship Id="rId'.($i + 10).'" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/slide" Target="slides/'.$file.'"/>';
        $parts['ppt/slides/'.$file] = '<?xml version="1.0"?><p:sld '.P_NS.' '.A_NS.'><p:cSld><p:spTree><p:sp><p:txBody>'
            .implode('', array_map(fn (string $p) => '<a:p><a:r><a:t>'.htmlspecialchars($p, ENT_XML1).'</a:t></a:r></a:p>', $paragraphs))
            .'</p:txBody></p:sp></p:spTree></p:cSld></p:sld>';
    }
    $rels .= '<Relationship Id="rId99" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/hyperlink" Target="https://example.test/x" TargetMode="External"/>';
    $parts['ppt/presentation.xml'] = '<?xml version="1.0"?><p:presentation '.P_NS.' '.R_NS.'><p:sldIdLst>'.$ids.'</p:sldIdLst></p:presentation>';
    $parts['ppt/_rels/presentation.xml.rels'] = '<?xml version="1.0"?><Relationships '.RELS_NS.'>'.$rels.'</Relationships>';

    return zipBytes($parts + $extra, deflate: true);
}

/**
 * Sheets in the workbook's order, each a list of rows; string cells go through the shared strings,
 * numbers stay inline.
 *
 * @param  array<string, list<list<string|int>>>  $sheets
 * @param  array<string, string>  $extra
 */
function workbook(array $sheets, array $extra = []): string
{
    $strings = [];
    $parts = ['[Content_Types].xml' => '<?xml version="1.0"?><Types/>'];
    $list = '';
    $rels = '';
    $n = 0;
    foreach ($sheets as $name => $rows) {
        $n++;
        $list .= '<sheet name="'.htmlspecialchars($name, ENT_XML1).'" sheetId="'.$n.'" r:id="rId'.$n.'"/>';
        $rels .= '<Relationship Id="rId'.$n.'" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet'.$n.'.xml"/>';
        $data = '';
        foreach ($rows as $row) {
            $data .= '<row>';
            foreach ($row as $cell) {
                if (is_int($cell)) {
                    $data .= '<c><v>'.$cell.'</v></c>';
                } else {
                    $index = array_search($cell, $strings, true);
                    if ($index === false) {
                        $strings[] = $cell;
                        $index = count($strings) - 1;
                    }
                    $data .= '<c t="s"><v>'.$index.'</v></c>';
                }
            }
            $data .= '</row>';
        }
        $parts['xl/worksheets/sheet'.$n.'.xml'] = '<?xml version="1.0"?><worksheet '.S_NS.'><sheetData>'.$data.'</sheetData></worksheet>';
    }
    $parts['xl/workbook.xml'] = '<?xml version="1.0"?><workbook '.S_NS.' '.R_NS.'><sheets>'.$list.'</sheets></workbook>';
    $parts['xl/_rels/workbook.xml.rels'] = '<?xml version="1.0"?><Relationships '.RELS_NS.'>'.$rels.'</Relationships>';
    $parts['xl/sharedStrings.xml'] = '<?xml version="1.0"?><sst '.S_NS.'>'.implode('', array_map(fn (string $t) => '<si><t>'.htmlspecialchars($t, ENT_XML1).'</t></si>', $strings)).'</sst>';

    return zipBytes($parts + $extra, deflate: true);
}
