<?php

namespace App\Domain\Platform\Documents;

use Illuminate\Process\Exceptions\ProcessTimedOutException;
use Illuminate\Support\Facades\Process;
use RuntimeException;

/**
 * Runs one poppler-utils binary on a file the worker wrote (P2-06 C-S3, D-C4, DC-1, CQ3 = A). Only
 * the worker calls it, and only pdfinfo, pdftotext and pdftoppm (and, for a transcription's batch,
 * pdfseparate and pdfunite):
 * - an argument list, never a shell string (no word of an argument is interpreted);
 * - an empty environment but PATH and LANG, in the given temporary directory;
 * - a wall-clock timeout, and where `prlimit` exists (Linux: the image, CI) an address-space and a
 *   CPU-time limit on the process itself;
 * - its standard output read up to a cap: one byte over, and the process is stopped and the result
 *   marked cut (the caller refuses it);
 * - no network namespace: Docker's default seccomp refuses `unshare` (checked 2026-11-20), so the
 *   process could open a socket, but these binaries make no network calls by design (05-SECURITY).
 */
final class PopplerRunner
{
    /** P2-06 C-S4: pdfseparate and pdfunite (the same package) cut a transcription batch's pages. */
    private const TOOLS = ['pdfinfo', 'pdftotext', 'pdftoppm', 'pdfseparate', 'pdfunite'];

    /**
     * @param  list<string>  $arguments
     */
    public function run(string $tool, array $arguments, string $directory, int $maxBytes): PopplerResult
    {
        if (! in_array($tool, self::TOOLS, true)) {
            throw new RuntimeException('not a poppler tool this app runs');
        }
        $limits = (array) config('prodmee.files.pdf');
        $timeout = is_int($limits['timeout_seconds'] ?? null) ? $limits['timeout_seconds'] : 60;
        $command = [$this->binary($tool), ...$arguments];
        $prlimit = $this->prlimit();
        if ($prlimit !== null) {
            $command = [$prlimit, '--as='.(is_int($limits['memory_bytes'] ?? null) ? $limits['memory_bytes'] : 536_870_912), '--cpu='.$timeout, '--', ...$command];
        }

        $process = Process::path($directory)->env(self::environment())->timeout($timeout)->start($command);
        $out = '';
        $cut = false;
        $timedOut = false;
        while ($process->running()) {
            $out .= $process->latestOutput();
            if (strlen($out) > $maxBytes) {
                $cut = true;
                $process->stop(0);
                break;
            }
            try {
                $process->ensureNotTimedOut();
            } catch (ProcessTimedOutException) {
                $timedOut = true;
                $process->stop(0);
                break;
            }
            usleep(10_000);
        }
        if ($cut || $timedOut) {
            return new PopplerResult(null, substr($out, 0, $maxBytes), $cut, $timedOut, '');
        }
        $result = $process->wait();
        $out .= $process->latestOutput();
        if (strlen($out) > $maxBytes) {
            return new PopplerResult(null, substr($out, 0, $maxBytes), true, false, '');
        }

        return new PopplerResult($result->exitCode(), $out, false, false, mb_substr($result->errorOutput(), 0, 500));
    }

    /** Whether the binaries are installed here (the API image's worker, CI, a developer's machine). */
    public function available(): bool
    {
        foreach (self::TOOLS as $tool) {
            if (! is_executable($this->binary($tool))) {
                return false;
            }
        }

        return true;
    }

    private function binary(string $tool): string
    {
        $dir = config('prodmee.files.pdf.bin_dir');
        if (is_string($dir) && $dir !== '') {
            return rtrim($dir, '/').'/'.$tool;
        }
        foreach (['/usr/bin', '/usr/local/bin', '/opt/homebrew/bin'] as $candidate) {
            if (is_executable($candidate.'/'.$tool)) {
                return $candidate.'/'.$tool;
            }
        }

        return '/usr/bin/'.$tool;
    }

    private function prlimit(): ?string
    {
        return config('prodmee.files.pdf.prlimit') === true && is_executable('/usr/bin/prlimit') ? '/usr/bin/prlimit' : null;
    }

    /**
     * Every inherited variable removed (a false value unsets it), then only PATH and LANG.
     *
     * @return array<string, string|false>
     */
    private static function environment(): array
    {
        $unset = array_map(fn () => false, getenv());

        return ['PATH' => '/usr/bin:/bin', 'LANG' => 'C.UTF-8'] + $unset;
    }
}
