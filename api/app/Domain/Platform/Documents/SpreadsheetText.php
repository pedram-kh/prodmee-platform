<?php

namespace App\Domain\Platform\Documents;

use SimpleXMLElement;

/**
 * An XLSX workbook's first sheet as text, for AI (P2-03 P4 = A): the shared strings and the cells of
 * `xl/worksheets/sheet1.xml`, one line per row, cells separated by tabs. Plain PHP over the ZIP
 * (ZipDirectory) and SimpleXML without network access; each part at most 5 MB once inflated.
 * Null when the workbook has no readable first sheet.
 */
final class SpreadsheetText
{
    private const PART_MAX_BYTES = 5 * 1024 * 1024;

    public static function fromXlsx(string $bytes, int $maxBytes, int $maxEntries): ?string
    {
        try {
            $strings = self::strings(ZipDirectory::read($bytes, 'xl/sharedStrings.xml', $maxBytes, $maxEntries, self::PART_MAX_BYTES));
            $sheet = ZipDirectory::read($bytes, 'xl/worksheets/sheet1.xml', $maxBytes, $maxEntries, self::PART_MAX_BYTES);
        } catch (DocumentRejected) {
            return null;
        }
        $xml = $sheet === null ? null : self::xml($sheet);
        if ($xml === null) {
            return null;
        }

        $lines = [];
        foreach ($xml->sheetData->row ?? [] as $row) {
            $cells = [];
            foreach ($row->c as $cell) {
                $value = (string) ($cell->v ?? '');
                $type = (string) ($cell['t'] ?? '');
                if ($type === 's') {
                    $value = $strings[(int) $value] ?? '';
                } elseif ($type === 'inlineStr') {
                    $value = (string) ($cell->is->t ?? '');
                }
                $cells[] = str_replace(["\t", "\n", "\r"], ' ', $value);
            }
            $lines[] = rtrim(implode("\t", $cells));
        }

        return implode("\n", $lines);
    }

    /** @return list<string> */
    private static function strings(?string $xml): array
    {
        $root = $xml === null ? null : self::xml($xml);
        if ($root === null) {
            return [];
        }
        $strings = [];
        foreach ($root->si as $si) {
            $text = (string) ($si->t ?? '');
            foreach ($si->r as $run) {
                $text .= (string) ($run->t ?? '');
            }
            $strings[] = $text;
        }

        return $strings;
    }

    private static function xml(string $xml): ?SimpleXMLElement
    {
        if (str_contains($xml, '<!DOCTYPE') || str_contains($xml, '<!ENTITY')) {
            return null;
        }
        $root = @simplexml_load_string($xml, SimpleXMLElement::class, LIBXML_NONET);

        return $root === false ? null : $root;
    }
}
