<?php

namespace App\Domain\Platform\Documents;

use App\Domain\Platform\Enums\RejectionReason;
use App\Domain\Platform\Services\DocumentText;
use XMLReader;

/**
 * The text of a Word, PowerPoint or Excel file, for AI (P2-03 walk fix W1, ruling R1). Plain PHP:
 * the ZIP directory (ZipDirectory, C7) and XMLReader, no package or extension beyond PHP's own.
 *
 * Only the parts needed are read: `word/document.xml`; the slides in the presentation's order; the
 * shared strings and every sheet's cells, sheet by sheet. Embedded images, macros, comments,
 * external links and every other part are never opened.
 *
 * Limits (config `prodmee.files.office_text`): each part at most `part_max_bytes` once inflated, all
 * parts together at most `total_max_bytes` (a compression bomb stops at the cap); at most
 * `max_parts` slides or sheets; XML with no DTD (a document carrying one is refused: no external
 * entities, no entity expansion), never loaded from the network, at most `max_depth` levels deep;
 * `max_milliseconds` per file. Only the first `$maxChars` characters are kept; the rest is read
 * only to be counted (re-walk fix X4: a long script is sent in part, "the first N of M"), within
 * the same inflate and time limits.
 *
 * `extract` returns the text and the whole document's length, or null when the file could not be
 * read (any limit, a damaged archive or XML). The file itself stays stored either way.
 */
final class OfficeText
{
    public const DOCX = 'application/vnd.openxmlformats-officedocument.wordprocessingml.document';

    public const PPTX = 'application/vnd.openxmlformats-officedocument.presentationml.presentation';

    public const XLSX = 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet';

    private const NS_W = 'http://schemas.openxmlformats.org/wordprocessingml/2006/main';

    private const NS_A = 'http://schemas.openxmlformats.org/drawingml/2006/main';

    private const NS_P = 'http://schemas.openxmlformats.org/presentationml/2006/main';

    private const NS_S = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';

    private const NS_R = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';

    private string $out = '';

    private int $chars = 0;

    private bool $full = false;

    /** Whitespace at the end of everything read so far (not counted in the total, as the text is trimmed). */
    private int $tail = 0;

    /** Text other than whitespace was left out past $maxChars. */
    private bool $overflow = false;

    private int $totalLeft;

    private float $deadline;

    private function __construct(
        private readonly string $bytes,
        private readonly int $maxChars,
        private readonly int $archiveMaxBytes,
        private readonly int $maxEntries,
        private readonly int $partMaxBytes,
        int $totalMaxBytes,
        private readonly int $maxParts,
        private readonly int $maxDepth,
        int $maxMilliseconds,
    ) {
        $this->totalLeft = $totalMaxBytes;
        $this->deadline = microtime(true) + $maxMilliseconds / 1000;
    }

    public static function reads(string $type): bool
    {
        return in_array($type, [self::DOCX, self::PPTX, self::XLSX], true);
    }

    public static function extract(string $type, string $bytes, int $maxChars): ?DocumentText
    {
        $limits = config('prodmee.files.office_text');
        $archive = config('prodmee.files.collections.project_document.max_bytes');
        $entries = config('prodmee.files.zip_max_entries');
        assert(is_array($limits) && is_int($archive) && is_int($entries));
        $int = fn (string $k): int => is_int($limits[$k] ?? null) ? $limits[$k] : 0;

        $reader = new self($bytes, $maxChars, $archive, $entries, $int('part_max_bytes'), $int('total_max_bytes'), $int('max_parts'), $int('max_depth'), $int('max_milliseconds'));
        try {
            match ($type) {
                self::DOCX => $reader->docx(),
                self::PPTX => $reader->pptx(),
                self::XLSX => $reader->xlsx(),
                default => throw new DocumentRejected(RejectionReason::WrongType, 'not an Office type read as text'),
            };
        } catch (DocumentRejected) {
            return null;
        }

        $text = rtrim($reader->out);
        $kept = mb_strlen($text, 'UTF-8');

        // Only text other than whitespace left out makes the document longer than what is sent.
        return new DocumentText($text, $reader->overflow ? max($reader->chars - $reader->tail, $kept + 1) : $kept);
    }

    private function docx(): void
    {
        $xml = $this->part('word/document.xml') ?? throw new DocumentRejected(RejectionReason::Damaged, 'no document part');
        $inText = false;
        $this->walk($xml, function (XMLReader $r) use (&$inText): void {
            if ($r->nodeType === XMLReader::ELEMENT && $r->namespaceURI === self::NS_W) {
                if ($r->localName === 't') {
                    $inText = ! $r->isEmptyElement;
                } elseif ($r->localName === 'tab') {
                    $this->append("\t");
                } elseif ($r->localName === 'br' || $r->localName === 'cr') {
                    $this->append("\n");
                }
            } elseif ($r->nodeType === XMLReader::END_ELEMENT && $r->namespaceURI === self::NS_W) {
                if ($r->localName === 't') {
                    $inText = false;
                } elseif ($r->localName === 'p') {
                    $this->append("\n");
                }
            } elseif ($inText && in_array($r->nodeType, [XMLReader::TEXT, XMLReader::SIGNIFICANT_WHITESPACE, XMLReader::CDATA], true)) {
                $this->append($r->value);
            }
        });
    }

    private function pptx(): void
    {
        $order = [];
        $this->walk($this->part('ppt/presentation.xml') ?? '', function (XMLReader $r) use (&$order): void {
            if ($r->nodeType === XMLReader::ELEMENT && $r->namespaceURI === self::NS_P && $r->localName === 'sldId') {
                $order[] = (string) $r->getAttributeNs('id', self::NS_R);
            }
        });
        $targets = $this->relationships('ppt/_rels/presentation.xml.rels', 'ppt/');
        $slides = array_values(array_filter(array_map(fn (string $id) => $targets[$id] ?? null, $order)));
        $this->limitParts(count($slides));

        foreach ($slides as $n => $path) {
            $xml = $this->part($path);
            if ($xml === null) {
                continue;
            }
            $this->append(($n === 0 ? '' : "\n").'Slide '.($n + 1)."\n");
            $inText = false;
            $this->walk($xml, function (XMLReader $r) use (&$inText): void {
                if ($r->namespaceURI !== self::NS_A && $r->nodeType !== XMLReader::TEXT && $r->nodeType !== XMLReader::SIGNIFICANT_WHITESPACE) {
                    return;
                }
                if ($r->nodeType === XMLReader::ELEMENT) {
                    if ($r->localName === 't') {
                        $inText = ! $r->isEmptyElement;
                    } elseif ($r->localName === 'br') {
                        $this->append("\n");
                    }
                } elseif ($r->nodeType === XMLReader::END_ELEMENT) {
                    if ($r->localName === 't') {
                        $inText = false;
                    } elseif ($r->localName === 'p') {
                        $this->append("\n");
                    }
                } elseif ($inText) {
                    $this->append($r->value);
                }
            });
        }
    }

    private function xlsx(): void
    {
        $sheets = [];
        $this->walk($this->part('xl/workbook.xml') ?? '', function (XMLReader $r) use (&$sheets): void {
            if ($r->nodeType === XMLReader::ELEMENT && $r->namespaceURI === self::NS_S && $r->localName === 'sheet') {
                $sheets[] = ['name' => (string) $r->getAttribute('name'), 'id' => (string) $r->getAttributeNs('id', self::NS_R)];
            }
        });
        $targets = $this->relationships('xl/_rels/workbook.xml.rels', 'xl/');
        $this->limitParts(count($sheets));
        $strings = $this->sharedStrings();

        $first = true;
        foreach ($sheets as $sheet) {
            $path = $targets[$sheet['id']] ?? null;
            $xml = $path === null ? null : $this->part($path);
            if ($xml === null) {
                continue;
            }
            $this->append(($first ? '' : "\n").'Sheet: '.$sheet['name']."\n");
            $first = false;
            $this->sheet($xml, $strings);
        }
    }

    /** @param  list<string>  $strings */
    private function sheet(string $xml, array $strings): void
    {
        $cells = [];
        $type = '';
        $value = null;
        $in = '';
        $this->walk($xml, function (XMLReader $r) use (&$cells, &$type, &$value, &$in, $strings): void {
            $s = $r->namespaceURI === self::NS_S;
            if ($r->nodeType === XMLReader::ELEMENT && $s) {
                if ($r->localName === 'row') {
                    $cells = [];
                    if ($r->isEmptyElement) {
                        $this->append("\n");
                    }
                } elseif ($r->localName === 'c') {
                    $type = (string) $r->getAttribute('t');
                    $value = null;
                    if ($r->isEmptyElement) {
                        $cells[] = '';
                    }
                } elseif ($r->localName === 'v' || $r->localName === 't') {
                    $in = $r->isEmptyElement ? '' : $r->localName;
                }
            } elseif ($r->nodeType === XMLReader::END_ELEMENT && $s) {
                if ($r->localName === 'v' || $r->localName === 't') {
                    $in = '';
                } elseif ($r->localName === 'c') {
                    $text = $type === 's' ? ($strings[(int) $value] ?? '') : (string) $value;
                    $cells[] = str_replace(["\t", "\n", "\r"], ' ', $text);
                } elseif ($r->localName === 'row') {
                    $this->append(rtrim(implode("\t", $cells))."\n");
                }
            } elseif ($in !== '' && in_array($r->nodeType, [XMLReader::TEXT, XMLReader::SIGNIFICANT_WHITESPACE, XMLReader::CDATA], true)) {
                $value = ($value ?? '').$r->value;
            }
        });
    }

    /** @return list<string> the workbook's shared strings (phonetic runs left out) */
    private function sharedStrings(): array
    {
        $xml = $this->part('xl/sharedStrings.xml');
        if ($xml === null) {
            return [];
        }
        $strings = [];
        $current = null;
        $inText = false;
        $phonetic = 0;
        $this->walk($xml, function (XMLReader $r) use (&$strings, &$current, &$inText, &$phonetic): void {
            if ($r->namespaceURI === self::NS_S && $r->nodeType === XMLReader::ELEMENT) {
                if ($r->localName === 'si') {
                    $current = '';
                    if ($r->isEmptyElement) {
                        $strings[] = '';
                        $current = null;
                    }
                } elseif ($r->localName === 'rPh' && ! $r->isEmptyElement) {
                    $phonetic++;
                } elseif ($r->localName === 't') {
                    $inText = ! $r->isEmptyElement && $phonetic === 0;
                }
            } elseif ($r->namespaceURI === self::NS_S && $r->nodeType === XMLReader::END_ELEMENT) {
                if ($r->localName === 'si') {
                    $strings[] = (string) $current;
                    $current = null;
                } elseif ($r->localName === 'rPh') {
                    $phonetic--;
                } elseif ($r->localName === 't') {
                    $inText = false;
                }
            } elseif ($inText && $current !== null && in_array($r->nodeType, [XMLReader::TEXT, XMLReader::SIGNIFICANT_WHITESPACE, XMLReader::CDATA], true)) {
                $current .= $r->value;
            }
        });

        return $strings;
    }

    /**
     * Internal relationships of a part, as paths in the archive (external targets ignored).
     *
     * @return array<string, string>
     */
    private function relationships(string $part, string $base): array
    {
        $targets = [];
        $this->walk($this->part($part) ?? '', function (XMLReader $r) use (&$targets, $base): void {
            if ($r->nodeType !== XMLReader::ELEMENT || $r->localName !== 'Relationship' || $r->getAttribute('TargetMode') === 'External') {
                return;
            }
            $target = (string) $r->getAttribute('Target');
            $path = str_starts_with($target, '/') ? substr($target, 1) : $base.$target;
            if ($path !== '' && ! str_contains($path, '..') && ! str_contains($path, "\0")) {
                $targets[(string) $r->getAttribute('Id')] = $path;
            }
        });

        return $targets;
    }

    /** One part, inflated within the per-part cap and what is left of the total; null when absent. */
    private function part(string $name): ?string
    {
        $this->tick();
        $max = min($this->partMaxBytes, $this->totalLeft);
        if ($max <= 0) {
            throw new DocumentRejected(RejectionReason::TooLarge, 'over the total inflated size');
        }
        $content = ZipDirectory::read($this->bytes, $name, $this->archiveMaxBytes, $this->maxEntries, $max);
        if ($content !== null) {
            $this->totalLeft -= strlen($content);
        }

        return $content;
    }

    /** @param  callable(XMLReader): void  $visit */
    private function walk(string $xml, callable $visit): void
    {
        if ($xml === '') {
            return;
        }
        if (stripos($xml, '<!DOCTYPE') !== false || stripos($xml, '<!ENTITY') !== false) {
            throw new DocumentRejected(RejectionReason::Damaged, 'a DTD in an Office part');
        }
        $previous = libxml_use_internal_errors(true);
        libxml_clear_errors();
        $reader = new XMLReader;
        try {
            if (! $reader->XML($xml, null, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING)) {
                throw new DocumentRejected(RejectionReason::Damaged, 'not XML');
            }
            $nodes = 0;
            while ($reader->read()) {
                if ($reader->depth > $this->maxDepth) {
                    throw new DocumentRejected(RejectionReason::Damaged, 'XML too deep');
                }
                if ((++$nodes & 1023) === 0) {
                    $this->tick();
                }
                $visit($reader);
            }
            if (libxml_get_errors() !== []) {
                throw new DocumentRejected(RejectionReason::Damaged, 'malformed XML');
            }
        } finally {
            $reader->close();
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }
    }

    private function limitParts(int $count): void
    {
        if ($count > $this->maxParts) {
            throw new DocumentRejected(RejectionReason::TooLarge, 'too many slides or sheets');
        }
    }

    private function tick(): void
    {
        if (microtime(true) >= $this->deadline) {
            throw new DocumentRejected(RejectionReason::TooLarge, 'over the time limit');
        }
    }

    /** Adds text up to $maxChars; past it, the text is only counted. */
    private function append(string $text): void
    {
        $length = mb_strlen($text, 'UTF-8');
        $room = $this->full ? 0 : $this->maxChars - $this->chars;
        if ($length <= $room) {
            $this->out .= $text;
        } else {
            if ($room > 0) {
                $this->out .= mb_substr($text, 0, $room, 'UTF-8');
            }
            $this->full = true;
            if (! $this->overflow && trim(mb_substr($text, max($room, 0), null, 'UTF-8')) !== '') {
                $this->overflow = true;
            }
        }
        $this->chars += $length;
        $trimmed = mb_strlen(rtrim($text), 'UTF-8');
        $this->tail = $trimmed === 0 ? $this->tail + $length : $length - $trimmed;
    }
}
