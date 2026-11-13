<?php

namespace App\Domain\Platform\Console;

use App\Domain\Platform\Jobs\CheckImageWorker;
use App\Domain\Platform\Storage\ObjectStore;
use GdImage;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

/**
 * Proves a running worker can process an image end to end (P1-04 C3; used by smoke-image.sh, and
 * useful after a deploy): puts a generated JPEG with an EXIF orientation under healthchecks/,
 * queues CheckImageWorker, waits for the WebP variant, checks it, and deletes both objects.
 * Writes no database rows.
 */
final class CheckWorkerCommand extends Command
{
    protected $signature = 'files:check-worker {--timeout=30 : Seconds to wait for the worker}';

    protected $description = 'Check that the queue worker can decode and re-encode an image';

    public function handle(ObjectStore $store): int
    {
        $prefix = 'healthchecks/'.Str::uuid7()->toString();
        $store->put($prefix.'/incoming', self::sample(), 'image/jpeg', 'no-store');
        CheckImageWorker::dispatch($prefix);

        $deadline = time() + max(1, (int) $this->option('timeout'));
        $variant = null;
        while ($variant === null && time() < $deadline) {
            usleep(250_000);
            $variant = $store->get($prefix.'/lg.webp');
        }
        $store->delete($prefix.'/incoming');
        $store->delete($prefix.'/lg.webp');

        $info = $variant === null ? false : getimagesizefromstring($variant);
        if ($info === false || $info[2] !== IMAGETYPE_WEBP || [$info[0], $info[1]] !== [40, 40]) {
            $this->error('The worker did not produce the expected 40×40 WebP variant.');

            return self::FAILURE;
        }
        $this->info('The worker processed an image: 80×40 JPEG (EXIF orientation 6) → 40×40 WebP.');

        return self::SUCCESS;
    }

    /** An 80×40 JPEG with an EXIF segment holding Orientation 6. */
    private static function sample(): string
    {
        $image = imagecreatetruecolor(80, 40);
        assert($image instanceof GdImage);
        ob_start();
        imagejpeg($image);
        $jpeg = (string) ob_get_clean();
        $ifd = pack('v', 1).pack('vvV', 0x0112, 3, 1).pack('v', 6)."\0\0".pack('V', 0);
        $payload = "Exif\0\0".'II'.pack('v', 42).pack('V', 8).$ifd;

        return substr($jpeg, 0, 2)."\xFF\xE1".pack('n', strlen($payload) + 2).$payload.substr($jpeg, 2);
    }
}
