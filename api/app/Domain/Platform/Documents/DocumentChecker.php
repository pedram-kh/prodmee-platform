<?php

namespace App\Domain\Platform\Documents;

use App\Domain\Platform\Enums\RejectionReason;
use App\Domain\Platform\Services\FileCollection;
use GdImage;

/**
 * Proves a document is what it was declared to be, from its whole content (P2-03, D3, D5; step 4 of
 * an upload, in the worker). Confirm already checked the first bytes; here:
 * - PDF: `%PDF-` and an `%%EOF` in the last 1,024 bytes; the page count (`/Type /Page` objects; null
 *   when it cannot be read, C1) and whether it is encrypted (`/Encrypt`; stored, never sent to AI);
 * - DOCX, XLSX, PPTX, Keynote: a ZIP (ZipDirectory, C7) holding the type's parts and no macro part;
 * - CSV: valid UTF-8 with no NUL byte;
 * - images: the header is the declared type within the side and pixel limits, and it decodes.
 *   The original is kept (P6 = A).
 *
 * LEGACY-01 Q6: the bytes come from a ByteSource. The worker passes the file it streamed to disk, and
 * the PDF and CSV checks read it in pieces of CHUNK bytes, so a 500 MB document is checked with a
 * few MB of memory. An image is still decoded in memory (20 MB at most by its type's limit).
 */
final class DocumentChecker
{
    private const IMAGE_TYPES = [IMAGETYPE_JPEG => 'image/jpeg', IMAGETYPE_PNG => 'image/png', IMAGETYPE_WEBP => 'image/webp'];

    /** Bytes read at once from a file (LEGACY-01 Q6). */
    public const CHUNK = 8 * 1024 * 1024;

    /** Bytes carried into the next piece, so a match across the cut is found once. */
    private const OVERLAP = 256;

    /** An image is decoded in memory; its type's limit is 20 MB, so anything far above is refused. */
    private const IMAGE_MAX_BYTES = 64 * 1024 * 1024;

    /**
     * @return array<string, int|bool|null> facts kept in the file's meta
     *
     * @throws DocumentRejected
     */
    public function check(string|ByteSource $bytes, string $declaredType, FileCollection $collection): array
    {
        $bytes = is_string($bytes) ? new StringSource($bytes) : $bytes;
        /** @var array<string, array{check: string, zip_parts?: list<string>}> $types */
        $types = config('prodmee.files.document_types');
        $rule = $types[$declaredType] ?? throw new DocumentRejected(RejectionReason::WrongType, 'type not accepted');

        return match ($rule['check']) {
            'pdf' => $this->pdf($bytes),
            'zip' => $this->zip($bytes, $rule['zip_parts'] ?? [], $collection),
            'csv' => $this->csv($bytes),
            'image' => $this->image($bytes, $declaredType, $collection),
            default => throw new DocumentRejected(RejectionReason::WrongType, 'type not accepted'),
        };
    }

    /** @return array<string, int|bool|null> */
    private function pdf(ByteSource $bytes): array
    {
        if ($bytes->slice(0, 5) !== '%PDF-') {
            throw new DocumentRejected(RejectionReason::WrongType, 'not a PDF');
        }
        $length = $bytes->length();
        if (! str_contains($bytes->slice(max(0, $length - 1024), 1024), '%%EOF')) {
            throw new DocumentRejected(RejectionReason::Damaged, 'no %%EOF');
        }
        $pages = 0;
        $encrypted = false;
        $carry = '';
        for ($at = 0; $at < $length; $at += self::CHUNK) {
            $buffer = $carry.$bytes->slice($at, self::CHUNK);
            $last = $at + self::CHUNK >= $length;
            // A match is counted in the piece where it starts, unless it starts in the carried tail.
            $limit = $last ? strlen($buffer) : strlen($buffer) - self::OVERLAP;
            if (preg_match_all('#/Type\s*/Page(?![a-zA-Z])#', $buffer, $m, PREG_OFFSET_CAPTURE) > 0) {
                foreach ($m[0] as $match) {
                    $pages += $match[1] < $limit ? 1 : 0;
                }
            }
            $encrypted = $encrypted || preg_match('#/Encrypt\s#', $buffer) === 1;
            $carry = $last ? '' : substr($buffer, $limit);
        }

        return ['pages' => $pages > 0 ? $pages : null, 'encrypted' => $encrypted];
    }

    /**
     * @param  list<string>  $parts
     * @return array<string, int|bool|null>
     */
    private function zip(ByteSource $bytes, array $parts, FileCollection $collection): array
    {
        $maxEntries = config('prodmee.files.zip_max_entries');
        assert(is_int($maxEntries));
        $names = ZipDirectory::names($bytes, $collection->maxBytes, $maxEntries);
        foreach ($parts as $part) {
            if (! in_array($part, $names, true)) {
                throw new DocumentRejected(RejectionReason::WrongType, 'missing '.$part);
            }
        }
        foreach ($names as $name) {
            if (strcasecmp(basename($name), 'vbaProject.bin') === 0) {
                throw new DocumentRejected(RejectionReason::Macros, 'macro part');
            }
        }

        return ['entries' => count($names)];
    }

    /** @return array<string, int|bool|null> */
    private function csv(ByteSource $bytes): array
    {
        $length = $bytes->length();
        $characters = 0;
        $carry = '';
        for ($at = 0; $at < $length || $carry !== ''; $at += self::CHUNK) {
            $buffer = $carry.$bytes->slice($at, self::CHUNK);
            $last = $at + self::CHUNK >= $length;
            // Never cut inside a UTF-8 sequence: keep a trailing lead byte and its continuation bytes.
            $cut = $last ? strlen($buffer) : self::safeCut($buffer);
            $piece = substr($buffer, 0, $cut);
            if (str_contains($piece, "\0") || ! mb_check_encoding($piece, 'UTF-8')) {
                throw new DocumentRejected(RejectionReason::WrongType, 'not UTF-8 text');
            }
            $characters += mb_strlen($piece, 'UTF-8');
            $carry = $last ? '' : substr($buffer, $cut);
            if ($last) {
                break;
            }
        }

        return ['characters' => $characters];
    }

    /** Where to cut a UTF-8 buffer so no sequence is split: before the last lead byte of the last four. */
    private static function safeCut(string $buffer): int
    {
        $end = strlen($buffer);
        for ($i = $end - 1; $i >= max(0, $end - 4); $i--) {
            $byte = ord($buffer[$i]);
            if ($byte < 0x80) {
                return $i + 1;
            }
            if ($byte >= 0xC0) {
                return $i;
            }
        }

        return $end;
    }

    /** @return array<string, int|bool|null> */
    private function image(ByteSource $source, string $declaredType, FileCollection $collection): array
    {
        if ($source->length() > self::IMAGE_MAX_BYTES) {
            throw new DocumentRejected(RejectionReason::TooLarge, 'image too large');
        }
        $bytes = $source instanceof StringSource ? $source->bytes() : $source->slice(0, $source->length());
        $info = @getimagesizefromstring($bytes);
        if ($info === false) {
            throw new DocumentRejected(RejectionReason::Undecodable, 'no image header');
        }
        [$width, $height, $type] = [$info[0], $info[1], $info[2]];
        if ((self::IMAGE_TYPES[$type] ?? null) !== $declaredType) {
            throw new DocumentRejected(RejectionReason::WrongType, 'another image type');
        }
        if ($width < 1 || $height < 1 || $width > $collection->maxSide || $height > $collection->maxSide || $width * $height > $collection->maxPixels) {
            throw new DocumentRejected(RejectionReason::TooManyPixels, 'outside the image limits');
        }
        $image = @imagecreatefromstring($bytes);
        if (! $image instanceof GdImage) {
            throw new DocumentRejected(RejectionReason::Undecodable, 'does not decode');
        }
        imagedestroy($image);

        return ['width' => $width, 'height' => $height];
    }
}
