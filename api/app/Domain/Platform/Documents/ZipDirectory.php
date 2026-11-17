<?php

namespace App\Domain\Platform\Documents;

use App\Domain\Platform\Enums\RejectionReason;

/**
 * The entry names of a ZIP package (DOCX, XLSX, PPTX, Keynote), read in plain PHP from the end of
 * central directory record and the central directory (P2-03 P2 = A: no `zip` extension in the
 * image). Only names are read, never contents.
 *
 * C7: refuses an archive over the size limit, an encrypted entry, a multi-disk or ZIP64 archive, and
 * any inconsistency (no end record, a directory outside the file, a count that does not match, a
 * local header missing or with another name, an unsafe name, too many entries).
 */
final class ZipDirectory
{
    private const EOCD = "PK\x05\x06";

    private const ZIP64_LOCATOR = "PK\x06\x07";

    private const CENTRAL = "PK\x01\x02";

    private const LOCAL = "PK\x03\x04";

    /**
     * @return list<string>
     *
     * @throws DocumentRejected
     */
    public static function names(string $bytes, int $maxBytes, int $maxEntries): array
    {
        return array_keys(self::entries($bytes, $maxBytes, $maxEntries));
    }

    /**
     * One entry's contents, stored or deflated, at most $maxSize bytes once inflated (a larger one,
     * or a zip bomb, is refused). P2-03: an Office file's parts read as text for AI (OfficeText, W1).
     *
     * @throws DocumentRejected
     */
    public static function read(string $bytes, string $name, int $maxBytes, int $maxEntries, int $maxSize): ?string
    {
        $entry = self::entries($bytes, $maxBytes, $maxEntries)[$name] ?? null;
        if ($entry === null) {
            return null;
        }
        if ($entry['size'] > $maxSize) {
            throw new DocumentRejected(RejectionReason::TooLarge, 'entry too large');
        }
        $local = self::unpack('vnameLength/vextraLength', $bytes, $entry['offset'] + 26, 4);
        $data = substr($bytes, $entry['offset'] + 30 + $local['nameLength'] + $local['extraLength'], $entry['compressedSize']);
        $content = match ($entry['method']) {
            0 => $data,
            8 => @gzinflate($data, $maxSize),
            default => false,
        };
        if (! is_string($content) || strlen($content) !== $entry['size']) {
            throw new DocumentRejected(RejectionReason::Damaged, 'entry does not inflate to its size');
        }

        return $content;
    }

    /**
     * @return array<string, array{method: int, compressedSize: int, size: int, offset: int}>
     *
     * @throws DocumentRejected
     */
    private static function entries(string $bytes, int $maxBytes, int $maxEntries): array
    {
        $length = strlen($bytes);
        if ($length > $maxBytes) {
            throw new DocumentRejected(RejectionReason::TooLarge, 'archive over the size limit');
        }
        if ($length < 22 || ! str_starts_with($bytes, self::LOCAL)) {
            throw new DocumentRejected(RejectionReason::WrongType, 'not a ZIP archive');
        }

        // The end record is within the last 22 + 65,535 bytes (its comment is at most 65,535).
        $searchFrom = max(0, $length - 65_557);
        $eocd = strrpos(substr($bytes, $searchFrom), self::EOCD);
        if ($eocd === false) {
            throw new DocumentRejected(RejectionReason::Damaged, 'no end of central directory');
        }
        $eocd += $searchFrom;
        if ($eocd + 22 > $length) {
            throw new DocumentRejected(RejectionReason::Damaged, 'truncated end record');
        }
        $end = self::unpack('vdisk/vcdDisk/vdiskEntries/ventries/VcdSize/VcdOffset/vcommentLength', $bytes, $eocd + 4, 18);
        if ($eocd + 22 + $end['commentLength'] !== $length) {
            throw new DocumentRejected(RejectionReason::Damaged, 'end record does not end the file');
        }
        if ($eocd >= 20 && substr($bytes, $eocd - 20, 4) === self::ZIP64_LOCATOR) {
            throw new DocumentRejected(RejectionReason::Damaged, 'ZIP64 is not accepted');
        }
        if (in_array(0xFFFF, [$end['disk'], $end['cdDisk'], $end['diskEntries'], $end['entries']], true)
            || in_array(0xFFFFFFFF, [$end['cdSize'], $end['cdOffset']], true)) {
            throw new DocumentRejected(RejectionReason::Damaged, 'ZIP64 is not accepted');
        }
        if ($end['disk'] !== 0 || $end['cdDisk'] !== 0 || $end['diskEntries'] !== $end['entries']) {
            throw new DocumentRejected(RejectionReason::Damaged, 'multi-disk archives are not accepted');
        }
        if ($end['entries'] > $maxEntries) {
            throw new DocumentRejected(RejectionReason::Damaged, 'too many entries');
        }
        if ($eocd !== $end['cdOffset'] + $end['cdSize']) {
            throw new DocumentRejected(RejectionReason::Damaged, 'central directory outside the file');
        }

        $names = [];
        $at = $end['cdOffset'];
        for ($i = 0; $i < $end['entries']; $i++) {
            if ($at + 46 > $eocd || substr($bytes, $at, 4) !== self::CENTRAL) {
                throw new DocumentRejected(RejectionReason::Damaged, 'bad central directory entry');
            }
            $entry = self::unpack('vmadeBy/vneeded/vflags/vmethod/vtime/vdate/Vcrc/VcompressedSize/Vsize/vnameLength/vextraLength/vcommentLength/vdiskStart/vinternal/Vexternal/VlocalOffset', $bytes, $at + 4, 42);
            if (($entry['flags'] & 0x0001) !== 0 || ($entry['flags'] & 0x0040) !== 0) {
                throw new DocumentRejected(RejectionReason::Encrypted, 'encrypted entry');
            }
            if ($entry['diskStart'] !== 0) {
                throw new DocumentRejected(RejectionReason::Damaged, 'multi-disk archives are not accepted');
            }
            if (in_array(0xFFFFFFFF, [$entry['compressedSize'], $entry['size'], $entry['localOffset']], true)) {
                throw new DocumentRejected(RejectionReason::Damaged, 'ZIP64 is not accepted');
            }
            $next = $at + 46 + $entry['nameLength'] + $entry['extraLength'] + $entry['commentLength'];
            if ($next > $eocd) {
                throw new DocumentRejected(RejectionReason::Damaged, 'entry runs past the directory');
            }
            $name = substr($bytes, $at + 46, $entry['nameLength']);
            self::checkName($name);
            self::checkLocal($bytes, $entry['localOffset'], $name, $end['cdOffset']);
            $names[$name] = ['method' => $entry['method'], 'compressedSize' => $entry['compressedSize'], 'size' => $entry['size'], 'offset' => $entry['localOffset']];
            $at = $next;
        }
        if ($at !== $eocd) {
            throw new DocumentRejected(RejectionReason::Damaged, 'entry count does not match the directory');
        }

        return $names;
    }

    private static function checkName(string $name): void
    {
        if ($name === '' || str_contains($name, "\0") || str_starts_with($name, '/') || str_contains($name, '\\')
            || preg_match('#(^|/)\.\.(/|$)#', $name) === 1) {
            throw new DocumentRejected(RejectionReason::Damaged, 'unsafe entry name');
        }
    }

    private static function checkLocal(string $bytes, int $offset, string $name, int $directoryStart): void
    {
        if ($offset + 30 > $directoryStart || substr($bytes, $offset, 4) !== self::LOCAL) {
            throw new DocumentRejected(RejectionReason::Damaged, 'local header missing');
        }
        $local = self::unpack('vnameLength/vextraLength', $bytes, $offset + 26, 4);
        if ($offset + 30 + $local['nameLength'] > $directoryStart || substr($bytes, $offset + 30, $local['nameLength']) !== $name) {
            throw new DocumentRejected(RejectionReason::Damaged, 'local header has another name');
        }
    }

    /** @return array<string, int> */
    private static function unpack(string $format, string $bytes, int $offset, int $length): array
    {
        $values = unpack($format, substr($bytes, $offset, $length));
        if ($values === false) {
            throw new DocumentRejected(RejectionReason::Damaged, 'truncated record');
        }

        /** @var array<string, int> $values */
        return $values;
    }
}
