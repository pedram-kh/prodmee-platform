<?php

namespace App\Domain\Platform\Images;

use App\Domain\Platform\Enums\RejectionReason;
use App\Domain\Platform\Services\FileCollection;
use GdImage;

/**
 * Decodes an uploaded image and writes new WebP variants (P1-04, P3 = A; inventory I5).
 *
 * Order matters:
 * 1. The header only (getimagesizefromstring): the real format must be the declared one, and the
 *    side and pixel limits are checked BEFORE anything is decoded (decompression bombs).
 * 2. Decode with GD; apply the JPEG EXIF orientation.
 * 3. Draw each variant onto a new canvas and encode it as WebP. Nothing of the original file is
 *    copied: EXIF (GPS included), comments and anything appended to the file are left behind.
 */
final class ImageProcessor
{
    private const TYPES = [IMAGETYPE_JPEG => 'image/jpeg', IMAGETYPE_PNG => 'image/png', IMAGETYPE_WEBP => 'image/webp'];

    /**
     * @return array{width: int, height: int, variants: array<string, string>} variant name => WebP bytes
     *
     * @throws ImageRejected
     */
    public function process(string $bytes, string $declaredType, FileCollection $collection, int $quality): array
    {
        $info = @getimagesizefromstring($bytes);
        if ($info === false) {
            throw new ImageRejected(RejectionReason::Undecodable);
        }
        [$width, $height, $type] = [$info[0], $info[1], $info[2]];
        if ((self::TYPES[$type] ?? null) !== $declaredType) {
            throw new ImageRejected(RejectionReason::WrongType);
        }
        if ($width < 1 || $height < 1) {
            throw new ImageRejected(RejectionReason::Undecodable);
        }
        if ($width > $collection->maxSide || $height > $collection->maxSide || $width * $height > $collection->maxPixels) {
            throw new ImageRejected(RejectionReason::TooManyPixels);
        }

        $image = @imagecreatefromstring($bytes);
        if (! $image instanceof GdImage) {
            throw new ImageRejected(RejectionReason::Undecodable);
        }
        if (! imageistruecolor($image)) {
            imagepalettetotruecolor($image);
        }
        if ($type === IMAGETYPE_JPEG) {
            $image = $this->orient($image, $this->orientation($bytes));
        }
        $width = imagesx($image);
        $height = imagesy($image);

        $variants = [];
        foreach ($collection->variants as $name => $variant) {
            $variants[$name] = $this->encode($this->resize($image, $variant[0], $variant[1], $variant[2] ?? null), $quality);
        }

        return ['width' => $width, 'height' => $height, 'variants' => $variants];
    }

    private function orientation(string $bytes): int
    {
        $stream = fopen('php://memory', 'r+b');
        if ($stream === false) {
            return 1;
        }
        fwrite($stream, $bytes);
        rewind($stream);
        $exif = @exif_read_data($stream);
        fclose($stream);
        $orientation = is_array($exif) ? ($exif['Orientation'] ?? 1) : 1;

        return is_int($orientation) ? $orientation : 1;
    }

    /** EXIF orientations 2-8: flips and rotations to the upright image. */
    private function orient(GdImage $image, int $orientation): GdImage
    {
        if (in_array($orientation, [2, 4, 5, 7], true)) {
            imageflip($image, IMG_FLIP_HORIZONTAL);
        }
        $angle = match ($orientation) {
            3, 4 => 180,
            5, 6 => -90,
            7, 8 => 90,
            default => 0,
        };
        if ($angle === 0) {
            return $image;
        }
        $rotated = imagerotate($image, $angle, 0);

        return $rotated instanceof GdImage ? $rotated : $image;
    }

    /**
     * cover: a centred square of at most $size; fit: within $size × $size, aspect kept. With a box
     * height (P2-03, a project's cover): cover crops the centred region of the box's aspect and
     * scales it to at most $size × $boxHeight; fit stays within $size × $boxHeight. Never upscales.
     */
    private function resize(GdImage $image, int $size, string $mode, ?int $boxHeight = null): GdImage
    {
        $width = imagesx($image);
        $height = imagesy($image);
        if ($boxHeight !== null && $mode === 'cover') {
            $aspect = $size / $boxHeight;
            [$sw, $sh] = $width / $height > $aspect ? [(int) round($height * $aspect), $height] : [$width, (int) round($width / $aspect)];
            [$sx, $sy] = [intdiv($width - $sw, 2), intdiv($height - $sh, 2)];
            $tw = min($size, $sw);
            $th = max(1, (int) round($tw / $aspect));
        } elseif ($boxHeight !== null) {
            $scale = min(1, $size / $width, $boxHeight / $height);
            [$sx, $sy, $sw, $sh] = [0, 0, $width, $height];
            $tw = max(1, (int) round($width * $scale));
            $th = max(1, (int) round($height * $scale));
        } elseif ($mode === 'cover') {
            $side = min($width, $height);
            $target = min($size, $side);
            [$sx, $sy, $sw, $sh, $tw, $th] = [intdiv($width - $side, 2), intdiv($height - $side, 2), $side, $side, $target, $target];
        } else {
            $scale = min(1, $size / max($width, $height));
            [$sx, $sy, $sw, $sh] = [0, 0, $width, $height];
            $tw = max(1, (int) round($width * $scale));
            $th = max(1, (int) round($height * $scale));
        }

        $canvas = imagecreatetruecolor(max(1, $tw), max(1, $th));
        assert($canvas instanceof GdImage);
        imagealphablending($canvas, false);
        imagesavealpha($canvas, true);
        $transparent = imagecolorallocatealpha($canvas, 0, 0, 0, 127);
        assert(is_int($transparent));
        imagefill($canvas, 0, 0, $transparent);
        imagecopyresampled($canvas, $image, 0, 0, $sx, $sy, max(1, $tw), max(1, $th), $sw, $sh);

        return $canvas;
    }

    private function encode(GdImage $image, int $quality): string
    {
        ob_start();
        imagewebp($image, null, $quality);

        return (string) ob_get_clean();
    }
}
