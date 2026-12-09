# LEGACY-01 — break-reverts

Each gate broken in the source, its test run (it must fail), the source restored byte for byte from a copy,
the test run again (it must pass). Run 2026-12-09 in `prodmee-legacy01` on `chunk/legacy-01`. Output as printed
(the summary lines of each Pest run).

## BR1 — Q1: the five secret tables are refused
Break: app/Console/Legacy/LegacyExport.php: `public const REFUSED = ['app_settings', 'sessions', 'personal_access_tokens', 'login_codes', 'password_reset_t` → `public const REFUSED = [];`
Test: tests/Feature/Platform/LegacyImportTest.php --filter "Q1: it refuses"
Broken (exit 1):
    FAILED  Tests\Feature\Platform\LegacyImportTest > Q1: it refuses an expor…
    FAILED  Tests\Feature\Platform\LegacyImportTest > Q1: it refuses an expor…
    FAILED  Tests\Feature\Platform\LegacyImportTest > Q1: it refuses an expor…
    FAILED  Tests\Feature\Platform\LegacyImportTest > Q1: it refuses an expor…
Restored (exit 0):
    Tests:    5 passed (20 assertions)

## BR2 — the dry run is rolled back
Break: app/Console/Legacy/LegacyImporter.php: `if ($dryRun) {
                DB::rollBack();
            }` → `if ($dryRun) {
                DB::commit();
            }`
Test: tests/Feature/Platform/LegacyImportTest.php --filter "dry-run writes nothing"
Broken (exit 1):
    FAILED  Tests\Feature\Platform\LegacyImportTest > --dry-run writes nothin…
    Failed asserting that two arrays are identical.
    Tests:    1 failed (5 assertions)
Restored (exit 0):
    Tests:    1 passed (5 assertions)

## BR3 — M5: an old id passes the same showcase check
Break: app/Domain/Slate/Services/PublicPages.php: `return $id !== null && in_array($id, $this->showcaseProjectIds($showcase), true)` → `return $id !== null`
Test: tests/Feature/Sales/LegacyShowcaseLinkTest.php --filter "same 404"
Broken (exit 1):
    FAILED  Tests\Feature\Sales\LegacyShowcaseLinkTest > an unknown old id, a…
    Failed asserting that 500 is identical to 404.
    Tests:    1 failed (1 assertions)
Restored (exit 0):
    Tests:    1 passed (20 assertions)

## BR4 — Q11: old usage is `legacy`, never counted
Break: app/Console/Legacy/LegacyImporter.php: `'key_source' => 'legacy',` → `'key_source' => 'platform',`
Test: tests/Feature/Platform/LegacyImportTest.php --filter "the whole made-up export"
Broken (exit 1):
    FAILED  Tests\Feature\Platform\LegacyImportTest > the whole made-up expor…
    Failed asserting that two arrays are identical.
    Tests:    1 failed (35 assertions)
Restored (exit 0):
    Tests:    1 passed (56 assertions)

## BR5 — an imported cover is not set until it is processed
Break: app/Console/Legacy/LegacyImporter.php: `$file = $this->file('project_cover', $type, $size, $row, ['project' => $project]);` → `$file = $this->file('project_cover', $type, $size, $row, ['project' => $project]);
                Project::qu`
Test: tests/Feature/Platform/LegacyImportTest.php --filter "pending imported file is never listed"
Broken (exit 1):
    FAILED  Tests\Feature\Platform\LegacyImportTest > a pending imported file…
    Failed asserting that Array &0 [
    Tests:    1 failed (4 assertions)
Restored (exit 0):
    Tests:    1 passed (4 assertions)

## BR6 — local and production only
Break: app/Console/Commands/LegacyImportCommand.php: `if (! $this->laravel->environment(['local', 'production'])) {` → `if (false) {`
Test: tests/Feature/Platform/LegacyImportTest.php --filter "it refuses outside local"
Broken (exit 1):
    FAILED  Tests\Feature\Platform\LegacyImportTest > it refuses outside loca…
    Failed asserting that 0 is identical to 1.
    FAILED  Tests\Feature\Platform\LegacyImportTest > it refuses outside loca…
    Failed asserting that 0 is identical to 1.
Restored (exit 0):
    Tests:    2 passed (6 assertions)

## BR7 — a source inside a repository is refused
Break: app/Console/Legacy/LegacyExport.php: `if (file_exists($dir.'/.git')) {` → `if (false) {`
Test: tests/Feature/Platform/LegacyImportTest.php --filter "inside a repository"
Broken (exit 1):
    FAILED  Tests\Feature\Platform\LegacyImportTest > it refuses a source ins…
    Tests:    1 failed (1 assertions)
Restored (exit 0):
    Tests:    1 passed (8 assertions)

