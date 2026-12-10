<?php

namespace App\Domain\Platform\Documents;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

/**
 * What the worker learns from a PDF with poppler (P2-06 C-S3, D-C4, DC-5 = A, DC-11 = A, C7):
 * - pdfinfo: the page count (replacing P2-03's regex, which misses pages inside compressed object
 *   streams) and whether it is password-protected or cannot be read at all (C7: never a crash);
 * - pdftotext: the whole text, and how many pages have text. A page "has text" with at least
 *   `page_text_min_chars` non-space characters; a PDF is `scanned` when under `scanned_below` of its
 *   pages have text, `mixed` when some do not, `text` otherwise.
 * The bytes are written to a fresh temporary directory, removed afterwards. A file the worker already
 * has on disk (LEGACY-01 Q6: a document up to 500 MB) is linked there instead, never read into memory.
 */
final class PdfReader
{
    public function __construct(private readonly PopplerRunner $poppler) {}

    public function available(): bool
    {
        return $this->poppler->available();
    }

    /**
     * Facts for the file's meta, and the text to keep (null when there is none to keep).
     *
     * @return array{meta: array<string, int|string|bool|list<int>|null>, text: string|null}
     */
    public function read(string|FileSource $bytes): array
    {
        return $this->inTemporaryDirectory($bytes, function (string $dir): array {
            $info = $this->poppler->run('pdfinfo', ['document.pdf'], $dir, 65_536);
            if ($info->timedOut || $info->cut) {
                return ['meta' => ['pdf' => 'unreadable', 'encrypted' => false], 'text' => null];
            }
            if (! $info->ok()) {
                // pdfinfo says "Incorrect password" for a PDF that needs one to open (C7).
                $protected = str_contains($info->errors, 'password');

                return ['meta' => ['pdf' => $protected ? 'protected' : 'unreadable', 'encrypted' => $protected], 'text' => null];
            }
            $pages = preg_match('/^Pages:\s+(\d+)/m', $info->output, $m) === 1 ? (int) $m[1] : null;
            $encrypted = preg_match('/^Encrypted:\s+yes/m', $info->output) === 1;
            $meta = ['pdf' => $encrypted ? 'protected' : 'ok', 'pages' => $pages, 'encrypted' => $encrypted];
            if ($encrypted || $pages === null || $pages === 0) {
                return ['meta' => $meta, 'text' => null];
            }

            $maxBytes = config('prodmee.files.pdf.text_max_bytes');
            $text = $this->poppler->run('pdftotext', ['-layout', '-enc', 'UTF-8', '-q', 'document.pdf', '-'], $dir, is_int($maxBytes) ? $maxBytes : 2_000_000);
            // LEGACY-02 A5 (TD-118): a PDF too large to read within the limit is "too long to read as
            // text", as one whose text is over the cap; it stays ready and opens.
            if ($text->cut || $text->timedOut) {
                return ['meta' => $meta + ['text' => 'too_long'], 'text' => null];
            }
            if (! $text->ok()) {
                return ['meta' => $meta + ['text' => 'unreadable'], 'text' => null];
            }

            return ['meta' => $meta + self::textFacts($text->output, $pages), 'text' => $text->output];
        });
    }

    /**
     * P2-06 C-S6 (QC6 = C, DC-10 = A): pages $from–$to as JPEG thumbnails at 96 dpi, by page number.
     *
     * @return array<int, string>
     */
    public function thumbnails(string|FileSource $bytes, int $from, int $to): array
    {
        return $this->inTemporaryDirectory($bytes, function (string $dir) use ($from, $to): array {
            $run = $this->poppler->run('pdftoppm', ['-jpeg', '-r', '96', '-f', (string) $from, '-l', (string) $to, 'document.pdf', 'page'], $dir, 1024);
            if (! $run->ok()) {
                return [];
            }
            $pages = [];
            foreach (glob($dir.'/page-*.jpg') ?: [] as $path) {
                if (preg_match('/page-0*(\d+)\.jpg$/', $path, $m) === 1) {
                    $pages[(int) $m[1]] = (string) file_get_contents($path);
                }
            }
            ksort($pages);

            return $pages;
        });
    }

    /** P2-06 C-S6: one page as a JPEG, its longer side $longSide pixels (a cover), or null. */
    public function page(string|FileSource $bytes, int $page, int $longSide): ?string
    {
        return $this->inTemporaryDirectory($bytes, function (string $dir) use ($page, $longSide): ?string {
            $run = $this->poppler->run('pdftoppm', ['-jpeg', '-f', (string) $page, '-l', (string) $page, '-scale-to', (string) $longSide, '-singlefile', 'document.pdf', 'cover'], $dir, 1024);

            return $run->ok() && is_file($dir.'/cover.jpg') ? (string) file_get_contents($dir.'/cover.jpg') : null;
        });
    }

    /**
     * The pages $from–$to (1-based) as one PDF (a transcription batch, C-S4), or null.
     */
    public function pages(string|FileSource $bytes, int $from, int $to): ?string
    {
        return $this->inTemporaryDirectory($bytes, function (string $dir) use ($from, $to): ?string {
            $split = $this->poppler->run('pdfseparate', ['-f', (string) $from, '-l', (string) $to, 'document.pdf', 'page-%d.pdf'], $dir, 1024);
            if (! $split->ok()) {
                return null;
            }
            $parts = array_map(fn (int $n) => 'page-'.$n.'.pdf', range($from, $to));
            foreach ($parts as $part) {
                if (! is_file($dir.'/'.$part)) {
                    return null;
                }
            }
            $joined = $this->poppler->run('pdfunite', [...$parts, 'batch.pdf'], $dir, 1024);
            $out = $dir.'/batch.pdf';

            return $joined->ok() && is_file($out) ? (string) file_get_contents($out) : null;
        });
    }

    /**
     * @return array{text: string, text_chars: int, text_pages: int, pages_without_text: list<int>}
     */
    public static function textFacts(string $text, int $pages): array
    {
        $min = config('prodmee.files.pdf.page_text_min_chars');
        $below = config('prodmee.files.pdf.scanned_below');
        $withText = 0;
        $without = [];
        // pdftotext ends every page with a form feed.
        $split = explode("\f", $text);
        for ($n = 1; $n <= $pages; $n++) {
            if (mb_strlen((string) preg_replace('/\s+/u', '', $split[$n - 1] ?? '')) >= (is_int($min) ? $min : 200)) {
                $withText++;
            } elseif (count($without) < 200) {
                $without[] = $n;
            }
        }
        $kind = match (true) {
            $withText < $pages * (is_float($below) || is_int($below) ? $below : 0.2) => 'scanned',
            $withText < $pages => 'mixed',
            default => 'text',
        };

        return ['text' => $kind, 'text_chars' => mb_strlen($text), 'text_pages' => $withText, 'pages_without_text' => $kind === 'mixed' ? $without : []];
    }

    /**
     * @template T
     *
     * @param  callable(string): T  $read
     * @return T
     */
    private function inTemporaryDirectory(string|FileSource $bytes, callable $read): mixed
    {
        $dir = sys_get_temp_dir().'/prodmee-pdf-'.Str::random(16);
        File::ensureDirectoryExists($dir, 0700);
        try {
            if ($bytes instanceof FileSource) {
                if (! @symlink($bytes->path(), $dir.'/document.pdf')) {
                    copy($bytes->path(), $dir.'/document.pdf');
                }
            } else {
                file_put_contents($dir.'/document.pdf', $bytes);
            }

            return $read($dir);
        } finally {
            File::deleteDirectory($dir);
        }
    }
}
