<?php

/*
| Test builders for P2-03 documents: real, small files of every accepted type, and crafted ZIP
| archives for each refusal of the plain-PHP ZIP reader (C7). Built here, not stored as binary blobs.
*/

/**
 * A ZIP archive of stored (uncompressed) entries. $broken crafts one defect:
 * encrypt | multidisk | zip64 | zip64locator | badoffset | count | localname | trailing | traversal.
 *
 * @param  array<string, string>  $entries
 */
function zipBytes(array $entries, ?string $broken = null): string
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
        $offset = strlen($local);
        $localName = $broken === 'localname' && $count === 0 ? 'x'.substr($name, 1) : $name;
        $local .= pack('VvvvvvVVVvv', 0x04034B50, 20, $flags, 0, 0, 0, $crc, $size, $size, strlen($localName), 0).$localName.$content;
        $central .= pack('VvvvvvvVVVvvvvvVV', 0x02014B50, 20, 20, $flags, 0, 0, 0, $crc, $size, $size, strlen($name), 0, 0, 0, 0, 0, $offset).$name;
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
        $stream = 'BT /F1 18 Tf 72 720 Td ('.$text.' '.($i + 1).') Tj ET';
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
