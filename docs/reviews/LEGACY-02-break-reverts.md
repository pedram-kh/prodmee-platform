# LEGACY-02 — break-reverts

Run 2026-12-10 on `chunk/legacy-02`, the working tree as committed. Each guard was broken by one
replacement in one file, its test run (it must fail), the file restored byte for byte, and the test run
again (it must pass). Output as printed (Pest's result lines; colours removed). R4 (the Greenlight test)
has no break-revert: its fix removes an order the database never promised (commit `a8461b5`).

### BR1 — R3: files:prune no longer keeps pending imported files

Broken: `app/Domain/Platform/Console/PruneFilesCommand.php`

```
$ composer test -- tests/Feature/Platform/PruneFilesTest.php --filter "R3 \(LEGACY-02\)"
  ⨯ R3 (LEGACY-02): a pending file the import wrote is never removed, w… 1.22s  
   FAILED  Tests\Feature\Platform\PruneFilesTest > R3…   AssertionFailedError   
  at tests/Feature/Platform/PruneFilesTest.php:180
  Tests:    1 failed (2 assertions)
(exit 1)
```

Restored:

```
  ✓ R3 (LEGACY-02): a pending file the import wrote is never removed, w… 1.17s  
  Tests:    1 passed (6 assertions)
(exit 0)
```

### BR2 — R5: every project proprietary, whatever its origin

Broken: `app/Console/Legacy/LegacyImporter.php`

```
$ composer test -- tests/Feature/Platform/LegacyImportTest.php --filter "the whole made-up export"
  ⨯ the whole made-up export is imported with every value map and rulin… 1.18s  
   FAILED  Tests\Feature\Platform\LegacyImportTest > the whole made-up expor…   
  Expected: Export 202612081957; database prodmee_test.\n
  at tests/Feature/Platform/LegacyImportTest.php:41
  Tests:    1 failed (3 assertions)
(exit 1)
```

Restored:

```
  ✓ the whole made-up export is imported with every value map and rulin… 1.21s  
  Tests:    1 passed (58 assertions)
(exit 0)
```

### BR3 — A3: the import no longer refuses a used database

Broken: `app/Console/Legacy/LegacyImporter.php`

```
$ composer test -- tests/Feature/Platform/LegacyImportTest.php --filter "A3: a database used"
  ⨯ A3: a database used since the import refuses a re-run of the same e… 1.27s  
  ⨯ A3: a database used since the import refuses a re-run of the same e… 0.20s  
  ⨯ A3: a database used since the import refuses a re-run of the same e… 0.19s  
   FAILED  Tests\Feature\Platform\LegacyImportTest > A3: a database used sin…   
  Failed asserting that 0 is identical to 1.
  at tests/Feature/Platform/LegacyImportTest.php:260
   FAILED  Tests\Feature\Platform\LegacyImportTest > A3: a database used sin…   
  Failed asserting that 0 is identical to 1.
  at tests/Feature/Platform/LegacyImportTest.php:260
   FAILED  Tests\Feature\Platform\LegacyImportTest > A3: a database used sin…   
  Failed asserting that 0 is identical to 1.
  at tests/Feature/Platform/LegacyImportTest.php:260
  Tests:    3 failed (6 assertions)
(exit 1)
```

Restored:

```
  ✓ A3: a database used since the import refuses a re-run of the same e… 1.30s  
  ✓ A3: a database used since the import refuses a re-run of the same e… 0.23s  
  ✓ A3: a database used since the import refuses a re-run of the same e… 0.22s  
  Tests:    3 passed (12 assertions)
(exit 0)
```

### BR4 — A3: a fresh export imported on top of an earlier one

Broken: `app/Console/Legacy/LegacyImporter.php`

```
$ composer test -- tests/Feature/Platform/LegacyImportTest.php --filter "A3: a fresh export"
  ⨯ A3: a fresh export is never imported on top of an earlier import; n… 1.31s  
   FAILED  Tests\Feature\Platform\LegacyImportTest > A3: a fresh export is n…   
  Failed asserting that 0 is identical to 1.
  at tests/Feature/Platform/LegacyImportTest.php:243
  Tests:    1 failed (2 assertions)
(exit 1)
```

Restored:

```
  ✓ A3: a fresh export is never imported on top of an earlier import; n… 1.32s  
  Tests:    1 passed (5 assertions)
(exit 0)
```

### BR5 — A1: the old bucket is written to (a delete after each read)

Broken: `app/Console/Legacy/LegacyBucket.php`

```
$ composer test -- tests/Feature/Platform/LegacyFilesCopyTest.php --filter "the old bucket is only read"
  ⨯ A1: the old bucket is only read: HEAD and GET, never a write, delet… 1.28s  
   FAILED  Tests\Feature\Platform\LegacyFilesCopyTest > A1: the old bucket i…   
  Failed asserting that 1 is identical to 0.
  at tests/Feature/Platform/LegacyFilesCopyTest.php:203
  Tests:    1 failed (2 assertions)
(exit 1)
```

Restored:

```
  ✓ A1: the old bucket is only read: HEAD and GET, never a write, delet… 1.37s  
  Tests:    1 passed (8 assertions)
(exit 0)
```

### BR6 — A1: TD-030 key check loosened to any key

Broken: `app/Console/Legacy/LegacyFilesCopier.php`

```
$ composer test -- tests/Feature/Platform/LegacyFilesCopyTest.php --filter "TD-030"
  ⨯ A1: TD-030: an old key outside its own project, or a target the ser… 1.32s  
  ⨯ A1: TD-030: an old key outside its own project, or a target the ser… 0.17s  
   FAILED  Tests\Feature\Platform\LegacyFilesCopyTest > A1: TD-030: an old k…   
  Expected: Manifest of export 202612081957; 5 files.\n
  at tests/Feature/Platform/LegacyFilesCopyTest.php:269
   FAILED  Tests\Feature\Platform\LegacyFilesCopyTest > A1: TD-030: an old k…   
  Expected: Manifest of export 202612081957; 5 files.\n
  at tests/Feature/Platform/LegacyFilesCopyTest.php:269
  Tests:    2 failed (8 assertions)
(exit 1)
```

Restored:

```
  ✓ A1: TD-030: an old key outside its own project, or a target the ser… 1.31s  
  ✓ A1: TD-030: an old key outside its own project, or a target the ser… 0.24s  
  Tests:    2 passed (12 assertions)
(exit 0)
```

### BR7 — A1: a missing or unreadable old bucket is not refused

Broken: `app/Console/Legacy/LegacyFilesCopier.php`

```
$ composer test -- tests/Feature/Platform/LegacyFilesCopyTest.php --filter "it refuses outside local"
  ⨯ A1: it refuses outside local and production, its own bucket as the…  1.27s  
   FAILED  Tests\Feature\Platform\LegacyFilesCopyTest > A1: it refuses outsi…   
  Expected: Manifest of export 202601010000; 5 files.\n
  at tests/Feature/Platform/LegacyFilesCopyTest.php:307
  Tests:    1 failed (11 assertions)
(exit 1)
```

Restored:

```
  ✓ A1: it refuses outside local and production, its own bucket as the…  1.27s  
  Tests:    1 passed (16 assertions)
(exit 0)
```

### BR8 — A2: the handover export is downloaded without checking for secret tables

Broken: `app/Console/Legacy/HandoverBucket.php`

```
$ composer test -- tests/Feature/Platform/LegacyFilesCopyTest.php --filter "A2: an export in the handover bucket"
  ⨯ A2: an export in the handover bucket with a table of secrets is ref… 1.29s  
   FAILED  Tests\Feature\Platform\LegacyFilesCopyTest > A2: an export in the…   
  Failed asserting that 0 is identical to 1.
  at tests/Feature/Platform/LegacyFilesCopyTest.php:340
  Tests:    1 failed (1 assertions)
(exit 1)
```

Restored:

```
  ✓ A2: an export in the handover bucket with a table of secrets is ref… 1.18s  
  Tests:    1 passed (5 assertions)
(exit 0)
```

### BR9 — A5: a PDF poppler cannot finish is left with no reading state

Broken: `app/Domain/Platform/Documents/PdfReader.php`

```
$ composer test -- tests/Feature/Documents/PdfReadingTest.php --filter "A5 \(LEGACY-02"
  ⨯ A5 (LEGACY-02, TD-118): a PDF too large to read in time is ready an… 2.19s  
   FAILED  Tests\Feature\Documents\PdfReadingTest > A5 (LEGACY-02, TD-118):…    
  Failed asserting that an array has the key 'text'.
  at tests/Feature/Documents/PdfReadingTest.php:137
  Tests:    1 failed (7 assertions)
(exit 1)
```

Restored:

```
  ✓ A5 (LEGACY-02, TD-118): a PDF too large to read in time is ready an… 3.21s  
  Tests:    1 passed (11 assertions)
(exit 0)
```

### BR10 — ruling 5: the SHA-256 comparison skipped

Broken: `app/Console/Legacy/LegacyFilesCopier.php` (`if ($newHash !== $oldHash)` → `if (false)`)

```
$ composer test -- tests/Feature/Platform/LegacyFilesCopyTest.php --filter "SHA-256 differs"
  ⨯ A1: a copy whose SHA-256 differs from the old object is failed, nev… 1.36s  
   FAILED  Tests\Feature\Platform\LegacyFilesCopyTest > A1: a copy whose SHA…   
  Failed asserting that 0 is identical to 1.
  at tests/Feature/Platform/LegacyFilesCopyTest.php:305
  Tests:    1 failed (2 assertions)
(exit 1)
```

Restored:

```
  ✓ A1: a copy whose SHA-256 differs from the old object is failed, nev… 1.31s  
  Tests:    1 passed (19 assertions)
(exit 0)
```

