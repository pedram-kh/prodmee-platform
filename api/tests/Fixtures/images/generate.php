<?php

/*
| Generates the image fixtures used by the API tests and the e2e suite (P1-04, plan T9), so no
| fixture is an unexplained binary. Run: php tests/Fixtures/images/generate.php [out-dir]
| The GPS coordinates are fake (40°25′N).
*/

$out = rtrim($argv[1] ?? __DIR__, '/');
@mkdir($out, 0777, true);

/** A width×height true-colour image: the left half red, the right half blue. */
function canvas(int $width, int $height): GdImage
{
    $image = imagecreatetruecolor(max(1, $width), max(1, $height));
    assert($image instanceof GdImage);

    return $image;
}

/**
 * @param  int<0, 255>  $r
 * @param  int<0, 255>  $g
 * @param  int<0, 255>  $b
 * @param  int<0, 127>  $alpha
 */
function color(GdImage $image, int $r, int $g, int $b, int $alpha = 0): int
{
    $color = imagecolorallocatealpha($image, $r, $g, $b, $alpha);
    assert(is_int($color));

    return $color;
}

function halves(int $width, int $height): GdImage
{
    $image = canvas($width, $height);
    imagefilledrectangle($image, 0, 0, intdiv($width, 2) - 1, $height - 1, color($image, 220, 20, 20));
    imagefilledrectangle($image, intdiv($width, 2), 0, $width - 1, $height - 1, color($image, 20, 20, 220));

    return $image;
}

function capture(callable $encode): string
{
    ob_start();
    $encode();

    return (string) ob_get_clean();
}

/** An EXIF APP1 segment: Orientation 6 (rotate 90° clockwise to view) and a GPS latitude. */
function exifSegment(): string
{
    $entry = fn (int $tag, int $type, int $count, string $value) => pack('vvV', $tag, $type, $count).str_pad($value, 4, "\0");
    $ifd0 = pack('v', 2)
        .$entry(0x0112, 3, 1, pack('v', 6))   // Orientation = 6
        .$entry(0x8825, 4, 1, pack('V', 38))  // GPS IFD at offset 38
        .pack('V', 0);
    $gps = pack('v', 2)
        .$entry(0x0001, 2, 2, "N\0")           // GPSLatitudeRef
        .$entry(0x0002, 5, 3, pack('V', 68))  // GPSLatitude, data at offset 68
        .pack('V', 0);
    $data = pack('VV', 40, 1).pack('VV', 25, 1).pack('VV', 0, 1);
    $tiff = 'II'.pack('v', 42).pack('V', 8).$ifd0.$gps.$data;
    $payload = "Exif\0\0".$tiff;

    return "\xFF\xE1".pack('n', strlen($payload) + 2).$payload;
}

// A JPEG with EXIF orientation 6 and GPS: 200×100, left half red.
$jpeg = capture(fn () => imagejpeg(halves(200, 100), null, 90));
file_put_contents("$out/photo-exif.jpg", substr($jpeg, 0, 2).exifSegment().substr($jpeg, 2));

// A PNG with transparency and a WebP.
$png = canvas(300, 200);
imagealphablending($png, false);
imagesavealpha($png, true);
imagefill($png, 0, 0, color($png, 0, 0, 0, 127));
imagefilledellipse($png, 150, 100, 180, 180, color($png, 220, 20, 20));
file_put_contents("$out/logo.png", capture(fn () => imagepng($png)));
file_put_contents("$out/plain.webp", capture(fn () => imagewebp(halves(300, 200), null, 80)));

// Not an image: HTML that claims to be a PNG.
file_put_contents("$out/not-an-image.png", "<html><body><script>alert('x')</script></body></html>\n");

// A JPEG magic number followed by garbage: passes the confirm check, fails to decode.
file_put_contents("$out/broken.jpg", "\xFF\xD8\xFF\xE0".str_repeat("\x00\x13\x37", 200));

// A side over 8,000 px: 9,000 × 10.
file_put_contents("$out/wide.png", capture(fn () => imagepng(canvas(9000, 10))));

// A decompression bomb: a 10,000 × 10,000 one-bit PNG (100 MP), a few KB on disk.
$side = 10000;
$row = "\0".str_repeat("\0", intdiv($side + 7, 8));
$deflate = deflate_init(ZLIB_ENCODING_DEFLATE, ['level' => 9]);
assert($deflate instanceof DeflateContext);
$idat = '';
for ($y = 0; $y < $side; $y++) {
    $idat .= deflate_add($deflate, $row, ZLIB_NO_FLUSH);
}
$idat .= deflate_add($deflate, '', ZLIB_FINISH);
$chunk = fn (string $type, string $data) => pack('N', strlen($data)).$type.$data.pack('N', crc32($type.$data));
file_put_contents("$out/bomb.png", "\x89PNG\r\n\x1A\n"
    .$chunk('IHDR', pack('NNCCCCC', $side, $side, 1, 0, 0, 0, 0))
    .$chunk('IDAT', $idat)
    .$chunk('IEND', ''));

echo "fixtures written to $out\n";
