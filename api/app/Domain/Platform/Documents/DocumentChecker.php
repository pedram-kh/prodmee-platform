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
 */
final class DocumentChecker
{
    private const IMAGE_TYPES = [IMAGETYPE_JPEG => 'image/jpeg', IMAGETYPE_PNG => 'image/png', IMAGETYPE_WEBP => 'image/webp'];

    /**
     * @return array<string, int|bool|null> facts kept in the file's meta
     *
     * @throws DocumentRejected
     */
    public function check(string $bytes, string $declaredType, FileCollection $collection): array
    {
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
    private function pdf(string $bytes): array
    {
        if (! str_starts_with($bytes, '%PDF-')) {
            throw new DocumentRejected(RejectionReason::WrongType, 'not a PDF');
        }
        if (! str_contains(substr($bytes, -1024), '%%EOF')) {
            throw new DocumentRejected(RejectionReason::Damaged, 'no %%EOF');
        }
        $pages = preg_match_all('#/Type\s*/Page(?![a-zA-Z])#', $bytes);

        return ['pages' => $pages > 0 ? $pages : null, 'encrypted' => preg_match('#/Encrypt\s#', $bytes) === 1];
    }

    /**
     * @param  list<string>  $parts
     * @return array<string, int|bool|null>
     */
    private function zip(string $bytes, array $parts, FileCollection $collection): array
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
    private function csv(string $bytes): array
    {
        if (str_contains($bytes, "\0") || ! mb_check_encoding($bytes, 'UTF-8')) {
            throw new DocumentRejected(RejectionReason::WrongType, 'not UTF-8 text');
        }

        return ['characters' => mb_strlen($bytes, 'UTF-8')];
    }

    /** @return array<string, int|bool|null> */
    private function image(string $bytes, string $declaredType, FileCollection $collection): array
    {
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
