<?php

namespace App\Console\Legacy;

use JsonException;

/**
 * The old platform's export (LEGACY-01, MIGRATION-PLAN §3): a folder of JSON files, one per table,
 * named `<table>_<yyyymmddhhmm>.json`, each `{"<table>": [rows]}`. Read only, never copied.
 *
 * Refused before anything is read: a folder inside a git repository or worktree (the export holds
 * real people's data and must never be near one); files from more than one export; a table this
 * import does not know; a missing imported table; and the five tables that hold secrets (ruling Q1),
 * which are never opened: they are named so the person deletes them from the export.
 */
final class LegacyExport
{
    /** Tables the import reads, in the old platform's names. */
    public const IMPORTED = ['users', 'invitations', 'buyers', 'projects', 'project_user', 'project_files', 'project_checklist', 'project_links', 'comments', 'pitches', 'showcases', 'showcase_project', 'usage_events'];

    /** Tables an export may hold that the import leaves alone (not opened). */
    public const IGNORED = ['cache', 'cache_locks', 'jobs', 'job_batches', 'failed_jobs', 'migrations'];

    /** Ruling Q1: tables with secrets. Their presence refuses the run; they are never opened. */
    public const REFUSED = ['app_settings', 'sessions', 'personal_access_tokens', 'login_codes', 'password_reset_tokens'];

    /** @var array<string, list<array<string, mixed>>> */
    private array $rows = [];

    /**
     * @param  array<string, string>  $files  table => file path
     * @param  array<string, string>  $hashes  table => SHA-256 of its file
     */
    private function __construct(
        public readonly string $path,
        public readonly string $suffix,
        private readonly array $files,
        public readonly array $hashes,
    ) {}

    /** @throws LegacyRefused */
    public static function open(string $path): self
    {
        $real = realpath($path);
        if ($real === false || ! is_dir($real)) {
            throw new LegacyRefused('The export folder does not exist.');
        }
        self::refuseInsideRepository($real, 'The export folder');

        $names = array_values(array_filter(scandir($real) ?: [], fn (string $n) => str_ends_with($n, '.json')));
        $files = [];
        $suffixes = [];
        foreach (self::checkNames($names) as $name => [$table, $suffix]) {
            $suffixes[$suffix] = true;
            if (in_array($table, self::IMPORTED, true)) {
                $files[$table] = $real.'/'.$name;
            }
        }
        if (count($suffixes) !== 1) {
            throw new LegacyRefused('The folder must hold exactly one export (one date suffix); found '.count($suffixes).'.');
        }
        $missing = array_values(array_diff(self::IMPORTED, array_keys($files)));
        if ($missing !== []) {
            throw new LegacyRefused('The export is missing tables: '.implode(', ', $missing).'.');
        }
        $hashes = [];
        foreach ($files as $table => $file) {
            $hashes[$table] = (string) hash_file('sha256', $file);
        }
        ksort($hashes);

        return new self($real, (string) array_key_first($suffixes), $files, $hashes);
    }

    /**
     * The export's file names, checked before anything is opened or downloaded: a table with
     * secrets (ruling Q1) or a file the import does not know refuses. Returns name => [table,
     * suffix] for every known file (imported or ignored).
     *
     * @param  list<string>  $names
     * @return array<string, array{0: string, 1: string}>
     *
     * @throws LegacyRefused
     */
    public static function checkNames(array $names): array
    {
        $known = [];
        $refused = [];
        $unknown = [];
        foreach ($names as $name) {
            if (preg_match('/^(.+)_(\d{12})\.json$/', $name, $m) !== 1) {
                $unknown[] = $name;

                continue;
            }
            $table = trim($m[1], '_');
            if (in_array($table, self::REFUSED, true)) {
                $refused[] = $name;
            } elseif (in_array($table, self::IMPORTED, true) || in_array($table, self::IGNORED, true)) {
                $known[$name] = [$table, $m[2]];
            } else {
                $unknown[] = $name;
            }
        }
        if ($refused !== []) {
            sort($refused);
            throw new LegacyRefused('The export holds tables with secrets, which the import never reads (ruling Q1). Delete these files from the export first: '.implode(', ', $refused).'.');
        }
        if ($unknown !== []) {
            sort($unknown);
            throw new LegacyRefused('The export holds files this import does not know: '.implode(', ', $unknown).'.');
        }

        return $known;
    }

    /**
     * A path outside every git repository and worktree (a `.git` folder or file in it or above it).
     *
     * @throws LegacyRefused
     */
    public static function refuseInsideRepository(string $real, string $what): void
    {
        for ($dir = $real; $dir !== dirname($dir); $dir = dirname($dir)) {
            if (file_exists($dir.'/.git')) {
                throw new LegacyRefused($what.' is inside a git repository or worktree; move it outside first.');
            }
        }
        if (str_starts_with($real.'/', rtrim(base_path(), '/').'/')) {
            throw new LegacyRefused($what.' is inside the application.');
        }
    }

    /**
     * The rows of one imported table, as the export has them.
     *
     * @return list<array<string, mixed>>
     *
     * @throws LegacyRefused
     */
    public function rows(string $table): array
    {
        if (isset($this->rows[$table])) {
            return $this->rows[$table];
        }
        $file = $this->files[$table] ?? throw new LegacyRefused("Not an imported table: {$table}.");
        try {
            $data = json_decode((string) file_get_contents($file), true, 64, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw new LegacyRefused("The {$table} file is not valid JSON.");
        }
        $list = is_array($data) ? ($data[$table] ?? null) : null;
        if (! is_array($list) || ! array_is_list($list)) {
            throw new LegacyRefused("The {$table} file is not {\"{$table}\": [rows]}.");
        }
        $rows = [];
        foreach ($list as $row) {
            if (! is_array($row) || ! array_key_exists('id', $row)) {
                throw new LegacyRefused("A row of {$table} has no id.");
            }
            /** @var array<string, mixed> $row */
            $rows[] = $row;
        }
        usort($rows, fn (array $a, array $b) => self::id($a) <=> self::id($b));

        return $this->rows[$table] = $rows;
    }

    /** @param  array<string, mixed>  $row */
    public static function id(array $row): int
    {
        $id = $row['id'] ?? null;

        return is_int($id) ? $id : (is_numeric($id) ? (int) $id : 0);
    }
}
