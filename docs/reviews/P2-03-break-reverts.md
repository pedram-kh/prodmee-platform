# P2-03 break-reverts

Status: run 2026-11-16 by Claude Code · Branch `chunk/p2-03-documents`, not pushed.

How each was run (`br7.py`, the P2-02 pattern):
- one mutation applied to the committed code;
- the named tests run;
- the exit code and the test runner's result lines kept verbatim;
- the file restored with `git checkout -- <file>`, and `git status --short` checked clean.

Mutations 1–15 are the plan's list (P2-03-plan.md, "Break-reverts (planned)"). BR16 is C7's macro check, and BR17–BR21 are C1's boundaries.

**Result: 21 mutations at `2f765e9`.**
- 20 made the named tests fail.
- **BR7 survived:** with the policy allowing a read partner, the upload was still refused (403) by
  setter S7, which re-reads the grant and refuses a write under a read grant (P2-02 C2). The test
  did not check which layer refused.
- Fix in `e71a4de` (test only): the test now also checks the policy's own answer, the list's `can`
  and the project's `can.manageDocuments`.
- **BR7 re-run at `e71a4de`: failed as expected** (the last entry below).

All 22 runs reverted clean.

Plan item 6 named "the StorageContract test"; the test that covers the disposition is
`DocumentFilesTest` ("a download URL carries the checked type…"), which BR6 runs.

## At `2f765e9`

### BR1 — The audience rule lets an external see budget documents

- File: `api/app/Domain/Slate/Services/ProjectAccess.php`
- Command (in `api/`): `php vendor/bin/pest tests/Feature/Documents/ProjectDocumentsTest.php tests/Feature/Documents/SicalaDocumentsTest.php --filter='D6, D17'`
- Exit code with the mutation: 1 (FAILED, as expected)

```
   FAIL  Tests\Feature\Documents\ProjectDocumentsTest
  ⨯ D6, D17: an external lists every collection but budget, and gets 404 for a budget document's URL; the scrip… 0.74s
   FAIL  Tests\Feature\Documents\SicalaDocumentsTest
  ⨯ D6, D17: an external cannot attach a budget document (422, the conversation stays usable); one attached bef… 0.16s
   FAILED  Tests\Feature\Documents\ProjectDocumentsTest > D6, D17: an external lists every collection but budget, an…
  Failed asserting that two arrays are identical.
  ➜ 132▕     expect(array_column((array) $list->json('data'), 'collection'))->toBe(['scripts'])
    133▕         ->and(array_column((array) $list->json('meta.collections'), 'key'))->toBe(['pitch_deck', 'scripts', 'bible', 'general'])
    134▕         ->and($list->json('data.0.addedBy'))->toBeNull()
    135▕         ->and($list->json('data.0.can'))->toBe(['manage' => false, 'remove' => false]);
   FAILED  Tests\Feature\Documents\SicalaDocumentsTest > D6, D17: an external cannot attach a budget document (422,…
  Expected response status code [422] but received 200.
Failed asserting that 200 is identical to 422.
  Tests:    2 failed (13 assertions)
```

- Reverted: `git checkout -- api/app/Domain/Slate/Services/ProjectAccess.php`; `git status --short -- <file>` after: `(clean)`

### BR2 — The document lookup behind the URL endpoint skips the audience check

- File: `api/app/Domain/Slate/Services/ProjectDocuments.php`
- Command (in `api/`): `php vendor/bin/pest tests/Feature/Documents/ProjectDocumentsTest.php --filter='D6, D17'`
- Exit code with the mutation: 1 (FAILED, as expected)

```
   FAIL  Tests\Feature\Documents\ProjectDocumentsTest
  ⨯ D6, D17: an external lists every collection but budget, and gets 404 for a budget document's URL; the scrip… 0.70s
   FAILED  Tests\Feature\Documents\ProjectDocumentsTest > D6, D17: an external lists every collection but budget, an…
  Expected response status code [404] but received 200.
Failed asserting that 200 is identical to 404.
    133▕         ->and(array_column((array) $list->json('meta.collections'), 'key'))->toBe(['pitch_deck', 'scripts', 'bible', 'general'])
    134▕         ->and($list->json('data.0.addedBy'))->toBeNull()
    135▕         ->and($list->json('data.0.can'))->toBe(['manage' => false, 'remove' => false]);
  Tests:    1 failed (10 assertions)
```

- Reverted: `git checkout -- api/app/Domain/Slate/Services/ProjectDocuments.php`; `git status --short -- <file>` after: `(clean)`

### BR3 — The send-time check on a Sícala reference removed (readable() looks a document up without the audience rule)

- File: `api/app/Domain/Slate/Services/ProjectDocuments.php`
- Command (in `api/`): `php vendor/bin/pest tests/Feature/Documents/SicalaDocumentsTest.php --filter='D6, D17'`
- Exit code with the mutation: 1 (FAILED, as expected)

```
   FAIL  Tests\Feature\Documents\SicalaDocumentsTest
  ⨯ D6, D17: an external cannot attach a budget document (422, the conversation stays usable); one attached bef… 0.74s
   FAILED  Tests\Feature\Documents\SicalaDocumentsTest > D6, D17: an external cannot attach a budget document (422,…
  Expected response status code [422] but received 200.
Failed asserting that 200 is identical to 422.
  Tests:    1 failed (7 assertions)
```

- Reverted: `git checkout -- api/app/Domain/Slate/Services/ProjectDocuments.php`; `git status --short -- <file>` after: `(clean)`

### BR4 — The confirm content check removed (the declared type trusted)

- File: `api/app/Domain/Platform/Actions/ConfirmUpload.php`
- Command (in `api/`): `php vendor/bin/pest tests/Feature/Platform/DocumentFilesTest.php --filter='renamed as another type'`
- Exit code with the mutation: 1 (FAILED, as expected)

```
   FAIL  Tests\Feature\Platform\DocumentFilesTest
  ✓ a file renamed as another type is refused, at confirm by its first bytes or in the worker by its content wi… 0.60s
  ✓ a file renamed as another type is refused, at confirm by its first bytes or in the worker by its content wi… 0.04s
  ✓ a file renamed as another type is refused, at confirm by its first bytes or in the worker by its content wi… 0.04s
  ✓ a file renamed as another type is refused, at confirm by its first bytes or in the worker by its content wi… 0.04s
  ✓ a file renamed as another type is refused, at confirm by its first bytes or in the worker by its content wi… 0.04s
  ✓ a file renamed as another type is refused, at confirm by its first bytes or in the worker by its content wi… 0.04s
  ✓ a file renamed as another type is refused, at confirm by its first bytes or in the worker by its content wi… 0.04s
  ✓ a file renamed as another type is refused, at confirm by its first bytes or in the worker by its content wi… 0.03s
  ✓ a file renamed as another type is refused, at confirm by its first bytes or in the worker by its content wi… 0.03s
  ⨯ a file renamed as another type is refused, at confirm by its first bytes or in the worker by its content wi… 0.04s
  ✓ a file renamed as another type is refused, at confirm by its first bytes or in the worker by its content wi… 0.04s
   FAILED  Tests\Feature\Platform\DocumentFilesTest > a file renamed as another type is refused, at confirm by its f…
  Failed asserting that two strings are identical.
     90▕     expect($file->status->value)->toBe('rejected')
  ➜  91▕         ->and($file->rejection_reason?->value)->toBe($reason)
     92▕         ->and(app(ObjectStore::class)->head($file->incomingKey()))->toBeNull()
     93▕         ->and(app(ObjectStore::class)->head($file->originalKey()))->toBeNull();
  Tests:    1 failed, 10 passed (53 assertions)
```

- Reverted: `git checkout -- api/app/Domain/Platform/Actions/ConfirmUpload.php`; `git status --short -- <file>` after: `(clean)`

### BR5 — The worker's package check removed (a ZIP without its main part accepted)

- File: `api/app/Domain/Platform/Documents/DocumentChecker.php`
- Command (in `api/`): `php vendor/bin/pest tests/Feature/Platform/DocumentFilesTest.php --filter='renamed as another type'`
- Exit code with the mutation: 1 (FAILED, as expected)

```
   FAIL  Tests\Feature\Platform\DocumentFilesTest
  ✓ a file renamed as another type is refused, at confirm by its first bytes or in the worker by its content wi… 0.61s
  ✓ a file renamed as another type is refused, at confirm by its first bytes or in the worker by its content wi… 0.04s
  ✓ a file renamed as another type is refused, at confirm by its first bytes or in the worker by its content wi… 0.04s
  ⨯ a file renamed as another type is refused, at confirm by its first bytes or in the worker by its content wi… 0.04s
  ⨯ a file renamed as another type is refused, at confirm by its first bytes or in the worker by its content wi… 0.04s
  ✓ a file renamed as another type is refused, at confirm by its first bytes or in the worker by its content wi… 0.04s
  ⨯ a file renamed as another type is refused, at confirm by its first bytes or in the worker by its content wi… 0.04s
  ✓ a file renamed as another type is refused, at confirm by its first bytes or in the worker by its content wi… 0.03s
  ✓ a file renamed as another type is refused, at confirm by its first bytes or in the worker by its content wi… 0.04s
  ✓ a file renamed as another type is refused, at confirm by its first bytes or in the worker by its content wi… 0.03s
  ✓ a file renamed as another type is refused, at confirm by its first bytes or in the worker by its content wi… 0.04s
   FAILED  Tests\Feature\Platform\DocumentFilesTest > a file renamed as another type is refused, at confirm by its f…
  Failed asserting that two strings are identical.
  ➜  90▕     expect($file->status->value)->toBe('rejected')
     91▕         ->and($file->rejection_reason?->value)->toBe($reason)
     92▕         ->and(app(ObjectStore::class)->head($file->incomingKey()))->toBeNull()
     93▕         ->and(app(ObjectStore::class)->head($file->originalKey()))->toBeNull();
   FAILED  Tests\Feature\Platform\DocumentFilesTest > a file renamed as another type is refused, at confirm by its f…
  Failed asserting that two strings are identical.
  ➜  90▕     expect($file->status->value)->toBe('rejected')
     91▕         ->and($file->rejection_reason?->value)->toBe($reason)
     92▕         ->and(app(ObjectStore::class)->head($file->incomingKey()))->toBeNull()
     93▕         ->and(app(ObjectStore::class)->head($file->originalKey()))->toBeNull();
   FAILED  Tests\Feature\Platform\DocumentFilesTest > a file renamed as another type is refused, at confirm by its f…
  Failed asserting that two strings are identical.
  ➜  90▕     expect($file->status->value)->toBe('rejected')
     91▕         ->and($file->rejection_reason?->value)->toBe($reason)
     92▕         ->and(app(ObjectStore::class)->head($file->incomingKey()))->toBeNull()
     93▕         ->and(app(ObjectStore::class)->head($file->originalKey()))->toBeNull();
  Tests:    3 failed, 8 passed (46 assertions)
```

- Reverted: `git checkout -- api/app/Domain/Platform/Documents/DocumentChecker.php`; `git status --short -- <file>` after: `(clean)`

### BR6 — `attachment` disposition dropped for DOCX (every type served inline)

- File: `api/app/Domain/Platform/Services/Files.php`
- Command (in `api/`): `php vendor/bin/pest tests/Feature/Platform/DocumentFilesTest.php --filter='a download URL carries'`
- Exit code with the mutation: 1 (FAILED, as expected)

```
   FAIL  Tests\Feature\Platform\DocumentFilesTest
  ⨯ a download URL carries the checked type, inline only for PDF and images, attachment otherwise, valid 60 sec… 0.63s
   FAILED  Tests\Feature\Platform\DocumentFilesTest > a download URL carries the checked type, inline only for PDF a…
  Expected: response-content-type=application/vnd.openxmlformats-officedocument.wordprocessingml.document&response-content-disposition=inline; filename="Bible.docx"; filename*=UTF-8''Bible.docx&X-Amz-Content-Sha256=UNSIGNED-PAYLOAD&X-Amz-Algorithm=AWS4-HMAC-SHA256&X-Amz-Credential=prodmee/20261116/us-east-1/s3/aws4_request&X-Amz-Date=20261116T032835Z&X-Amz-SignedHeaders=host&X-Amz-Expires=60&X-Amz-Signature=c59bd592ad6f1cec6227d9437d7646870c9df4368b6b380e960670a062cdf45e
    172▕     expect($q['response-content-type'] ?? null)->toBe('application/pdf')
    174▕         ->and($q['X-Amz-Expires'] ?? null)->toBe('60')
    177▕         ->and(Http::get($inline)->header('Content-Type'))->toBe('application/pdf')
  Tests:    1 failed (8 assertions)
```

- Reverted: `git checkout -- api/app/Domain/Platform/Services/Files.php`; `git status --short -- <file>` after: `(clean)`

### BR7 — A read partner allowed to upload

- File: `api/app/Domain/Slate/Policies/ProjectPolicy.php`
- Command (in `api/`): `php vendor/bin/pest tests/Feature/Documents/ProjectDocumentsTest.php --filter='D7, P16'`
- Exit code with the mutation: 0 (PASSED — the mutation survived)

```
   PASS  Tests\Feature\Documents\ProjectDocumentsTest
  ✓ D7, P16: a partner with edit uploads (the owner's row, its company recorded), removes only its own; a read…  0.78s
  Tests:    1 passed (22 assertions)
```

- Reverted: `git checkout -- api/app/Domain/Slate/Policies/ProjectPolicy.php`; `git status --short -- <file>` after: `(clean)`

### BR8 — A partner allowed to remove another company's upload

- File: `api/app/Domain/Slate/Policies/ProjectPolicy.php`
- Command (in `api/`): `php vendor/bin/pest tests/Feature/Documents/ProjectDocumentsTest.php --filter='D7, P16'`
- Exit code with the mutation: 1 (FAILED, as expected)

```
   FAIL  Tests\Feature\Documents\ProjectDocumentsTest
  ⨯ D7, P16: a partner with edit uploads (the owner's row, its company recorded), removes only its own; a read…  0.68s
   FAILED  Tests\Feature\Documents\ProjectDocumentsTest > D7, P16: a partner with edit uploads (the owner's row, its…
  Failed asserting that two arrays are identical.
    175▕     expect(array_column((array) $list->json('data'), 'addedBy'))->toBe([null, null])
  ➜ 176▕         ->and(array_column((array) $list->json('data'), 'can'))->toBe([['manage' => true, 'remove' => false], ['manage' => true, 'remove' => true]]);
  Tests:    1 failed (9 assertions)
```

- Reverted: `git checkout -- api/app/Domain/Slate/Policies/ProjectPolicy.php`; `git status --short -- <file>` after: `(clean)`

### BR9 — `added_as_company_id` taken from input, not the grant

- File: `api/app/Domain/Slate/Actions/ManageDocuments.php`
- Command (in `api/`): `php vendor/bin/pest tests/Feature/Documents/ProjectDocumentsTest.php --filter='D7, P16'`
- Exit code with the mutation: 1 (FAILED, as expected)

```
   FAIL  Tests\Feature\Documents\ProjectDocumentsTest
  ⨯ D7, P16: a partner with edit uploads (the owner's row, its company recorded), removes only its own; a read…  0.68s
   FAILED  Tests\Feature\Documents\ProjectDocumentsTest > D7, P16: a partner with edit uploads (the owner's row, its…
  Failed asserting that two arrays are identical.
  ➜ 170▕     expect([$file->company_id, $file->uploaded_by, $theirs->added_by, $theirs->added_as_company_id])->toBe([$s['acme']->id, $bea->id, $bea->id, $beta->id])
    171▕         ->and(inCompany($beta, fn () => CompanyFile::query()->count()))->toBe(0);
  Tests:    1 failed (5 assertions)
```

- Reverted: `git checkout -- api/app/Domain/Slate/Actions/ManageDocuments.php`; `git status --short -- <file>` after: `(clean)`

### BR10 — The 20-per-collection limit removed

- File: `api/app/Domain/Slate/Actions/ManageDocuments.php`
- Command (in `api/`): `php vendor/bin/pest tests/Feature/Documents/ProjectDocumentsTest.php --filter='20 documents per collection'`
- Exit code with the mutation: 1 (FAILED, as expected)

```
   FAIL  Tests\Feature\Documents\ProjectDocumentsTest
  ⨯ 20 documents per collection: the 21st is refused at request and at confirm; another collection still takes…  0.65s
   FAILED  Tests\Feature\Documents\ProjectDocumentsTest > 20 documents per collection: the 21st is refused at reques…
  Expected response status code [422] but received 201.
Failed asserting that 201 is identical to 422.
  Tests:    1 failed (1 assertions)
```

- Reverted: `git checkout -- api/app/Domain/Slate/Actions/ManageDocuments.php`; `git status --short -- <file>` after: `(clean)`

### BR11 — Auto-fill asks for (and fills) fields that are not empty

- File: `api/app/Domain/Slate/Services/Autofill.php`
- Command (in `api/`): `php vendor/bin/pest tests/Feature/Documents/AutofillTest.php --filter='asks only for the empty fields'`
- Exit code with the mutation: 1 (FAILED, as expected)

```
   FAIL  Tests\Feature\Documents\AutofillTest
  ⨯ a run reads the pitch deck first, asks only for the empty fields, and suggests them validated; nothing is w… 0.71s
   FAILED  Tests\Feature\Documents\AutofillTest > a run reads the pitch deck first, asks only for the empty fields,…
  Failed asserting that two arrays are identical.
     61▕     expect($result->json('data.status'))->toBe('ready')
  ➜  62▕         ->and($result->json('data.fields'))->toBe(['genre' => 'thriller', 'tagline' => 'One night in Madrid.', 'language' => 'Spanish'])
     63▕         ->and($content[0])->toBe(['type' => 'text', 'text' => 'Attached document: deck.pdf'])
     64▕         ->and($content[1]['type'] ?? null)->toBe('document')
     65▕         ->and($content[2])->toBe(['type' => 'text', 'text' => 'Attached document: script.pdf'])
  Tests:    1 failed (8 assertions)
```

- Reverted: `git checkout -- api/app/Domain/Slate/Services/Autofill.php`; `git status --short -- <file>` after: `(clean)`

### BR12 — Auto-fill (one-shot calls) ignores the cap

- File: `api/app/Domain/Sicala/Services/OneShot.php`
- Command (in `api/`): `php vendor/bin/pest tests/Feature/Documents/AutofillTest.php --filter='the cap reached'`
- Exit code with the mutation: 1 (FAILED, as expected)

```
   FAIL  Tests\Feature\Documents\AutofillTest
  ⨯ the cap reached, Sícala off or an archived project refuse a run before any call                              0.71s
   FAILED  Tests\Feature\Documents\AutofillTest > the cap reached, Sícala off or an archived project refuse a run be…
  Expected response status code [422] but received 202.
Failed asserting that 202 is identical to 422.
  Tests:    1 failed (5 assertions)
```

- Reverted: `git checkout -- api/app/Domain/Sicala/Services/OneShot.php`; `git status --short -- <file>` after: `(clean)`

### BR13 — The `prodmee_document` reference sent on the wire

- File: `api/app/Domain/Sicala/Conversations/Attachments.php`
- Command (in `api/`): `php vendor/bin/pest tests/Feature/Documents/SicalaDocumentsTest.php --filter='an owner discusses a PDF'`
- Exit code with the mutation: 1 (FAILED, as expected)

```
   FAIL  Tests\Feature\Documents\SicalaDocumentsTest
  ⨯ an owner discusses a PDF and an image: blocks are built at send, the message stores only references, the tr… 0.76s
   FAILED  Tests\Feature\Documents\SicalaDocumentsTest > an owner discusses a PDF and an image: blocks are built at…
  Failed asserting that two arrays are identical.
  ➜ 110▕         ->and(sentTexts($fake, 0))->toBe(['Attached document: deck.pdf', 'Attached document: still.png', 'What is this?'])
    113▕         ->and(wireProblems($fake))->toBe([])
  Tests:    1 failed (10 assertions)
```

- Reverted: `git checkout -- api/app/Domain/Sicala/Conversations/Attachments.php`; `git status --short -- <file>` after: `(clean)`

### BR14 — `files:prune` ignores live document links

- File: `api/app/Domain/Slate/SlateServiceProvider.php`
- Command (in `api/`): `php vendor/bin/pest tests/Feature/Documents/ProjectDocumentsTest.php --filter='D14'`
- Exit code with the mutation: 1 (FAILED, as expected)

```
   FAIL  Tests\Feature\Documents\ProjectDocumentsTest
  ⨯ D14: removal is soft; files:prune deletes the object after 30 days, and keeps a file a live link names       0.69s
   FAILED  Tests\Feature\Documents\ProjectDocumentsTest > D14: removal is soft; files:prune deletes the object after…
    287▕     expect(app(ObjectStore::class)->head($key($gone->file_id)))->toBeNull()
  ➜ 288▕         ->and(app(ObjectStore::class)->head($key($kept->file_id)))->not->toBeNull()
    289▕         ->and(inCompany($s['acme'], fn () => ProjectDocument::query()->withTrashed()->findOrFail($gone->id)->deleted_by))->toBe($s['owner']->id);
  Tests:    1 failed (9 assertions)
```

- Reverted: `git checkout -- api/app/Domain/Slate/SlateServiceProvider.php`; `git status --short -- <file>` after: `(clean)`

### BR15 — The card's cover strip overflows (wider than the card)

- File: `web/src/doors/slate/ProjectCard.vue`
- Command (in `web/`): `bash -lc "source ~/.nvm/nvm.sh >/dev/null && nvm use >/dev/null && npm run e2e -- e2e/slate-documents.spec.ts --project=desktop"`
- Exit code with the mutation: 1 (FAILED, as expected)

```
  ✓  1 [seed] › e2e/seed.setup.ts:6:1 › the e2e API reads no .env file: only the empty environment file and the variables set (167ms)
  ✓  2 [seed] › e2e/seed.setup.ts:13:1 › seed a fresh database with one owner per project and two companies each (4.5s)
  ✓  3 [setup] › e2e/auth.setup.ts:8:3 › sign in by code (desktop owner) (1.0s)
  ✓  4 [setup] › e2e/auth.setup.ts:8:3 › sign in by code (phone owner) (910ms)
  ✘  5 [desktop] › e2e/slate-documents.spec.ts:35:1 › documents: upload a PDF, an image and a CSV; open, discuss, auto-fill, a cover on the card; an external never sees Budget (22.0s)
    Error: desktop cover: the card fits
    - Expected  - 1
    + Received  + 3
    +   "card__cover: 296.0–494.8 outside 296.0–438.0",
    test-results/runs/2026-11-16T03-28-42-858Z/artifacts/slate-documents-documents--eb32c--external-never-sees-Budget-desktop/test-failed-1.png
  1 failed
  4 passed (34.9s)
```

- Reverted: `git checkout -- web/src/doors/slate/ProjectCard.vue`; `git status --short -- <file>` after: `(clean)`

### BR16 — C7: the macro check removed (a DOCX with vbaProject.bin accepted)

- File: `api/app/Domain/Platform/Documents/DocumentChecker.php`
- Command (in `api/`): `php vendor/bin/pest tests/Feature/Platform/DocumentFilesTest.php --filter='renamed as another type'`
- Exit code with the mutation: 1 (FAILED, as expected)

```
   FAIL  Tests\Feature\Platform\DocumentFilesTest
  ✓ a file renamed as another type is refused, at confirm by its first bytes or in the worker by its content wi… 0.60s
  ✓ a file renamed as another type is refused, at confirm by its first bytes or in the worker by its content wi… 0.04s
  ✓ a file renamed as another type is refused, at confirm by its first bytes or in the worker by its content wi… 0.04s
  ✓ a file renamed as another type is refused, at confirm by its first bytes or in the worker by its content wi… 0.04s
  ✓ a file renamed as another type is refused, at confirm by its first bytes or in the worker by its content wi… 0.04s
  ⨯ a file renamed as another type is refused, at confirm by its first bytes or in the worker by its content wi… 0.04s
  ✓ a file renamed as another type is refused, at confirm by its first bytes or in the worker by its content wi… 0.04s
  ✓ a file renamed as another type is refused, at confirm by its first bytes or in the worker by its content wi… 0.03s
  ✓ a file renamed as another type is refused, at confirm by its first bytes or in the worker by its content wi… 0.04s
  ✓ a file renamed as another type is refused, at confirm by its first bytes or in the worker by its content wi… 0.03s
  ✓ a file renamed as another type is refused, at confirm by its first bytes or in the worker by its content wi… 0.03s
   FAILED  Tests\Feature\Platform\DocumentFilesTest > a file renamed as another type is refused, at confirm by its f…
  Failed asserting that two strings are identical.
  ➜  90▕     expect($file->status->value)->toBe('rejected')
     91▕         ->and($file->rejection_reason?->value)->toBe($reason)
     92▕         ->and(app(ObjectStore::class)->head($file->incomingKey()))->toBeNull()
     93▕         ->and(app(ObjectStore::class)->head($file->originalKey()))->toBeNull();
  Tests:    1 failed, 10 passed (52 assertions)
```

- Reverted: `git checkout -- api/app/Domain/Platform/Documents/DocumentChecker.php`; `git status --short -- <file>` after: `(clean)`

### BR17 — C1 boundary: 24 MB in total becomes exclusive (exactly 24 MB skipped)

- File: `api/app/Domain/Sicala/Services/DocumentBlocks.php`
- Command (in `api/`): `php vendor/bin/pest tests/Feature/Documents/DocumentBlocksTest.php --filter='24 MB in total'`
- Exit code with the mutation: 1 (FAILED, as expected)

```
   FAIL  Tests\Feature\Documents\DocumentBlocksTest
  ⨯ 24 MB in total is sent; one byte more is skipped; a smaller document after a skipped one still fits          0.63s
   FAILED  Tests\Feature\Documents\DocumentBlocksTest > 24 MB in total is sent; one byte more is skipped; a smaller…
  Failed asserting that two arrays are identical.
  ➜  50▕     expect($exact['sent'])->toBe(['exact'])
     51▕         ->and($over['skipped'])->toBe(['over' => 'over_turn_budget'])
     52▕         ->and($then['sent'])->toBe(['big', 'ten'])
     53▕         ->and($then['skipped'])->toBe(['eleven' => 'over_turn_budget']);
  Tests:    1 failed (2 assertions)
```

- Reverted: `git checkout -- api/app/Domain/Sicala/Services/DocumentBlocks.php`; `git status --short -- <file>` after: `(clean)`

### BR18 — C1 boundary: 100 pages becomes exclusive (a 100-page PDF skipped)

- File: `api/app/Domain/Sicala/Services/DocumentBlocks.php`
- Command (in `api/`): `php vendor/bin/pest tests/Feature/Documents/DocumentBlocksTest.php --filter='100 PDF pages'`
- Exit code with the mutation: 1 (FAILED, as expected)

```
   FAIL  Tests\Feature\Documents\DocumentBlocksTest
  ⨯ 100 PDF pages are sent, 101 are not; an unknown page count takes the whole budget                            0.60s
   FAILED  Tests\Feature\Documents\DocumentBlocksTest > 100 PDF pages are sent, 101 are not; an unknown page count t…
  Failed asserting that two arrays are identical.
  ➜  59▕     expect(selection([factsWith($pdf, ['pages' => 100, 'originalName' => 'hundred'])])['sent'])->toBe(['hundred'])
     60▕         ->and(selection([factsWith($pdf, ['pages' => 101, 'originalName' => 'more'])])['skipped'])->toBe(['more' => 'too_many_pages'])
  Tests:    1 failed (2 assertions)
```

- Reverted: `git checkout -- api/app/Domain/Sicala/Services/DocumentBlocks.php`; `git status --short -- <file>` after: `(clean)`

### BR19 — C1 boundary: the image byte limit becomes exclusive

- File: `api/app/Domain/Sicala/Services/DocumentBlocks.php`
- Command (in `api/`): `php vendor/bin/pest tests/Feature/Documents/DocumentBlocksTest.php --filter='an image of 8,000 px'`
- Exit code with the mutation: 1 (FAILED, as expected)

```
   FAIL  Tests\Feature\Documents\DocumentBlocksTest
  ⨯ an image of 8,000 px and 7.5 MB is sent; one more pixel or byte is not                                       0.62s
   FAILED  Tests\Feature\Documents\DocumentBlocksTest > an image of 8,000 px and 7.5 MB is sent; one more pixel or b…
  Failed asserting that two arrays are identical.
  ➜  70▕     expect(selection([factsWith($png, ['width' => 8000, 'sizeBytes' => 7_864_320, 'originalName' => 'edge'])])['sent'])->toBe(['edge'])
     71▕         ->and(selection([factsWith($png, ['width' => 8001, 'originalName' => 'wide'])])['skipped'])->toBe(['wide' => 'too_large'])
     72▕         ->and(selection([factsWith($png, ['sizeBytes' => 7_864_321, 'originalName' => 'heavy'])])['skipped'])->toBe(['heavy' => 'too_large']);
  Tests:    1 failed (2 assertions)
```

- Reverted: `git checkout -- api/app/Domain/Sicala/Services/DocumentBlocks.php`; `git status --short -- <file>` after: `(clean)`

### BR20 — C1 boundary: the text limit becomes exclusive (60,000 characters skipped)

- File: `api/app/Domain/Sicala/Services/DocumentBlocks.php`
- Command (in `api/`): `php vendor/bin/pest tests/Feature/Documents/DocumentBlocksTest.php --filter='a CSV of 60,000 characters'`
- Exit code with the mutation: 1 (FAILED, as expected)

```
   FAIL  Tests\Feature\Documents\DocumentBlocksTest
  ⨯ a CSV of 60,000 characters is sent whole; 60,001 is skipped; an XLSX is sent as its first sheet's rows       0.64s
   FAILED  Tests\Feature\Documents\DocumentBlocksTest > a CSV of 60,000 characters is sent whole; 60,001 is skipped;…
  Failed asserting that two arrays are identical.
  ➜  91▕     expect($s['sent'])->toBe(['fits', 'sheet'])
     92▕         ->and($s['skipped'])->toBe(['long' => 'too_large'])
     93▕         ->and(mb_strlen(is_string($s['blocks'][1]['text'] ?? null) ? $s['blocks'][1]['text'] : ''))->toBe(60_000)
     94▕         ->and($s['blocks'][3]['text'] ?? null)->toBe("Item\tAmount\nCast\t120000\nLocations\t45000");
  Tests:    1 failed (4 assertions)
```

- Reverted: `git checkout -- api/app/Domain/Sicala/Services/DocumentBlocks.php`; `git status --short -- <file>` after: `(clean)`

### BR21 — C1: five blocks a turn becomes six

- File: `api/app/Domain/Sicala/Services/DocumentBlocks.php`
- Command (in `api/`): `php vendor/bin/pest tests/Feature/Documents/DocumentBlocksTest.php --filter='five documents a turn'`
- Exit code with the mutation: 1 (FAILED, as expected)

```
   FAIL  Tests\Feature\Documents\DocumentBlocksTest
  ⨯ five documents a turn: the sixth is dropped; three for auto-fill                                             0.61s
   FAILED  Tests\Feature\Documents\DocumentBlocksTest > five documents a turn: the sixth is dropped; three for auto-…
  Failed asserting that two arrays are identical.
  ➜  79▕     expect(selection($six)['sent'])->toBe(['d1', 'd2', 'd3', 'd4', 'd5'])
     80▕         ->and(selection($six)['skipped'])->toBe(['d6' => 'over_turn_budget'])
     81▕         ->and(selection($six, 3)['sent'])->toBe(['d1', 'd2', 'd3']);
  Tests:    1 failed (2 assertions)
```

- Reverted: `git checkout -- api/app/Domain/Sicala/Services/DocumentBlocks.php`; `git status --short -- <file>` after: `(clean)`

## BR7 re-run at `e71a4de`

### BR7 (re-run) — A read partner allowed to upload

- File: `api/app/Domain/Slate/Policies/ProjectPolicy.php`
- Command (in `api/`): `php vendor/bin/pest tests/Feature/Documents/ProjectDocumentsTest.php --filter='D7, P16'`
- Exit code with the mutation: 1 (FAILED, as expected)

```
   FAIL  Tests\Feature\Documents\ProjectDocumentsTest
  ⨯ D7, P16: a partner with edit uploads (the owner's row, its company recorded), removes only its own; a read…  0.72s
   FAILED  Tests\Feature\Documents\ProjectDocumentsTest > D7, P16: a partner with edit uploads (the owner's row, its…
  Failed asserting that two arrays are identical.
    189▕     expect(listedNames($s['project'], $bh))->toBe(['owner.pdf']);
  ➜ 192▕     expect(array_column((array) getJson("/api/v1/projects/{$s['project']->id}/documents", $bh)->assertOk()->json('data'), 'can'))->toBe([['manage' => false, 'remove' => false]])
    193▕         ->and(getJson("/api/v1/projects/{$s['project']->id}", $bh)->assertOk()->json('data.can.manageDocuments'))->toBeFalse();
    196▕     expect(inCompany($s['acme'], fn () => CompanyFile::query()->withTrashed()->count()))->toBe(2);
  Tests:    1 failed (18 assertions)
```

- Reverted: `git checkout -- api/app/Domain/Slate/Policies/ProjectPolicy.php`; `git status --short -- <file>` after: `(clean)`

## Walk fixes, at `344a40e`

15 mutations of the walk fixes' rules (W1 OfficeText's limits, what is read and marked readable; W2 the fade; W3 the hover-only pause, the raised stack, the tap that kept the panel open; W4 the escaping). **15 of 15 made the named tests fail; all reverted clean.**

### WF1 — W4: formatReply no longer escapes the model text first

- File: `web/src/shared/sicala/formatReply.ts`
- Command (in `web/`): `bash -lc "source ~/.nvm/nvm.sh >/dev/null && nvm use >/dev/null && npx vitest run src/shared/sicala/formatReply.spec.ts src/shared/sicala/SicalaPanel.spec.ts"`
- Exit code with the mutation: 1 (FAILED, as expected)

```
 ❯ src/shared/sicala/formatReply.spec.ts (15 tests | 9 failed) 16ms
     × formats lists, numbered lists, headings and fenced code blocks 2ms
     × a script tag is shown as text, never as markup 3ms
     × an image with an event handler is shown as text, never as markup 1ms
     × HTML inside bold is shown as text, never as markup 1ms
     × HTML inside a code span is shown as text, never as markup 2ms
     × HTML inside a code block is shown as text, never as markup 1ms
     × an entity is shown as text, never as markup 1ms
     × a list item with a style tag is shown as text, never as markup 1ms
     × escapes the five HTML characters 0ms
 ❯ src/shared/sicala/SicalaPanel.spec.ts (7 tests | 1 failed) 168ms
     × formats a reply (bold, a list, code) and shows HTML in a reply as text 7ms
 Test Files  2 failed (2)
      Tests  10 failed | 12 passed (22)
⎯⎯⎯⎯⎯⎯ Failed Tests 10 ⎯⎯⎯⎯⎯⎯⎯
 FAIL  src/shared/sicala/SicalaPanel.spec.ts > SicalaPanel: documents > formats a reply (bold, a list, code) and shows HTML in a reply as text
AssertionError: expected <img src="x" …(1)></img> to be null
- Expected:
+ Received:
    361|     expect(bubble.querySelector('code')?.textContent).toBe('Luis')
    362|     expect(bubble.querySelector('img, script')).toBeNull()
    364|     expect((window as unknown as { hacked?: number }).hacked).toBeUnde…
 FAIL  src/shared/sicala/formatReply.spec.ts > formatReply (P2-03 walk fix W4, TD-057) > formats lists, numbered lists, headings and fenced code blocks
AssertionError: expected '<p>Run:</p><pre><code>npm run *dev* <…' to be '<p>Run:</p><pre><code>npm run *dev* &…' // Object.is equality
Expected: "<p>Run:</p><pre><code>npm run *dev* &lt;x&gt;</code></pre><p>Done</p>"
Received: "<p>Run:</p><pre><code>npm run *dev* <x></code></pre><p>Done</p>"
     40|     expect(formatReply('## Summary\nText')).toBe('<p><strong>Summary</…
 FAIL  src/shared/sicala/formatReply.spec.ts > formatReply (P2-03 walk fix W4, TD-057) > a script tag is shown as text, never as markup
AssertionError: unexpected <script> in <p><script>alert(1)</script></p>: expected false to be true // Object.is equality
- Expected
+ Received
 FAIL  src/shared/sicala/formatReply.spec.ts > formatReply (P2-03 walk fix W4, TD-057) > an image with an event handler is shown as text, never as markup
AssertionError: unexpected <img> in <p><img src=x onerror=alert(1)></p>: expected false to be true // Object.is equality
- Expected
+ Received
 FAIL  src/shared/sicala/formatReply.spec.ts > formatReply (P2-03 walk fix W4, TD-057) > HTML inside bold is shown as text, never as markup
AssertionError: unexpected <b> in <p><strong><b onclick="x()">bold</b></strong></p>: expected false to be true // Object.is equality
- Expected
+ Received
 FAIL  src/shared/sicala/formatReply.spec.ts > formatReply (P2-03 walk fix W4, TD-057) > HTML inside a code span is shown as text, never as markup
```

- Reverted: `git checkout -- web/src/shared/sicala/formatReply.ts`; `git status --short -- <file>` after: `(clean)`

### WF2 — W1: a part carrying a DTD is no longer refused

- File: `api/app/Domain/Platform/Documents/OfficeText.php`
- Command (in `api/`): `php vendor/bin/pest tests/Feature/Documents/OfficeTextTest.php --filter='XXE and billion laughs'`
- Exit code with the mutation: 1 (FAILED, as expected)

```
   FAIL  Tests\Feature\Documents\OfficeTextTest
  ⨯ XXE and billion laughs: a part carrying a DTD is refused; nothing is fetched or expanded                     0.65s
   FAILED  Tests\Feature\Documents\OfficeTextTest > XXE and billion laughs: a part carrying a DTD is refused; nothin…
  Failed asserting that '' is null.
  ➜  94▕     expect(OfficeText::extract(DOCX_T, wordDocument([], [], $xxe), 60_000))->toBeNull()
     95▕         ->and(OfficeText::extract(DOCX_T, wordDocument([], [], $laughs), 60_000))->toBeNull()
     96▕         ->and(OfficeText::extract(DOCX_T, wordDocument([], [], $external), 60_000))->toBeNull()
     97▕         ->and(OfficeText::extract(XLSX_T, workbook(['A' => [['x']]], []), 60_000))->not->toBeNull();
  Tests:    1 failed (1 assertions)
```

- Reverted: `git checkout -- api/app/Domain/Platform/Documents/OfficeText.php`; `git status --short -- <file>` after: `(clean)`

### WF3 — W1: no XML depth limit

- File: `api/app/Domain/Platform/Documents/OfficeText.php`
- Command (in `api/`): `php vendor/bin/pest tests/Feature/Documents/OfficeTextTest.php --filter='XML nested deeper'`
- Exit code with the mutation: 1 (FAILED, as expected)

```
   FAIL  Tests\Feature\Documents\OfficeTextTest
  ⨯ XML nested deeper than 64 levels, malformed XML and too many sheets are refused; 60 levels are read          0.54s
   FAILED  Tests\Feature\Documents\OfficeTextTest > XML nested deeper than 64 levels, malformed XML and too many she…
  Failed asserting that 'deep' is null.
    102▕     expect(OfficeText::extract(DOCX_T, wordDocument([], [], $nested(60)), 60_000))->toBe('deep')
  ➜ 103▕         ->and(OfficeText::extract(DOCX_T, wordDocument([], [], $nested(70)), 60_000))->toBeNull()
    104▕         ->and(OfficeText::extract(DOCX_T, wordDocument([], [], '<w:document '.W_NS.'><w:body><w:p>'), 60_000))->toBeNull();
    107▕     expect(OfficeText::extract(XLSX_T, workbook(['A' => [['a']], 'B' => [['b']]]), 60_000))->not->toBeNull()
  Tests:    1 failed (2 assertions)
```

- Reverted: `git checkout -- api/app/Domain/Platform/Documents/OfficeText.php`; `git status --short -- <file>` after: `(clean)`

### WF4 — W1: no per-part inflate cap (only the total)

- File: `api/app/Domain/Platform/Documents/OfficeText.php`
- Command (in `api/`): `php vendor/bin/pest tests/Feature/Documents/OfficeTextTest.php --filter='a compression bomb'`
- Exit code with the mutation: 1 (FAILED, as expected)

```
   FAIL  Tests\Feature\Documents\OfficeTextTest
  ⨯ a compression bomb is refused at the per-part cap, and many parts at the total cap                           0.55s
   FAILED  Tests\Feature\Documents\OfficeTextTest > a compression bomb is refused at the per-part cap, and many part…
  Failed asserting that 'aaaa\n
     64▕     expect(strlen($bomb))->toBeLessThan(5_000)
  ➜  65▕         ->and(OfficeText::extract(DOCX_T, $bomb, 1_000_000))->toBeNull();
  Tests:    1 failed (2 assertions)
```

- Reverted: `git checkout -- api/app/Domain/Platform/Documents/OfficeText.php`; `git status --short -- <file>` after: `(clean)`

### WF5 — W1: no total inflate cap (only per part)

- File: `api/app/Domain/Platform/Documents/OfficeText.php`
- Command (in `api/`): `php vendor/bin/pest tests/Feature/Documents/OfficeTextTest.php --filter='a compression bomb'`
- Exit code with the mutation: 1 (FAILED, as expected)

```
   FAIL  Tests\Feature\Documents\OfficeTextTest
  ⨯ a compression bomb is refused at the per-part cap, and many parts at the total cap                           0.58s
   FAILED  Tests\Feature\Documents\OfficeTextTest > a compression bomb is refused at the per-part cap, and many part…
  Failed asserting that 'Sheet: A\n
     70▕     expect(OfficeText::extract(XLSX_T, workbook(['A' => $sheet, 'B' => $sheet]), 1_000_000))->not->toBeNull()
  ➜  71▕         ->and(OfficeText::extract(XLSX_T, workbook(['A' => $sheet, 'B' => $sheet, 'C' => $sheet]), 1_000_000))->toBeNull();
  Tests:    1 failed (4 assertions)
```

- Reverted: `git checkout -- api/app/Domain/Platform/Documents/OfficeText.php`; `git status --short -- <file>` after: `(clean)`

### WF6 — W1: no time limit per file

- File: `api/app/Domain/Platform/Documents/OfficeText.php`
- Command (in `api/`): `php vendor/bin/pest tests/Feature/Documents/OfficeTextTest.php --filter='over the time limit'`
- Exit code with the mutation: 1 (FAILED, as expected)

```
   FAIL  Tests\Feature\Documents\OfficeTextTest
  ⨯ a file over the time limit is refused                                                                        0.60s
   FAILED  Tests\Feature\Documents\OfficeTextTest > a file over the time limit is refused
  Failed asserting that 'Anything' is null.
  ➜ 114▕     expect(OfficeText::extract(DOCX_T, wordDocument(['Anything']), 60_000))->toBeNull();
    118▕     expect(OfficeText::reads('application/vnd.apple.keynote'))->toBeFalse()
  Tests:    1 failed (1 assertions)
```

- Reverted: `git checkout -- api/app/Domain/Platform/Documents/OfficeText.php`; `git status --short -- <file>` after: `(clean)`

### WF7 — W1: reading does not stop past the character cap

- File: `api/app/Domain/Platform/Documents/OfficeText.php`
- Command (in `api/`): `php vendor/bin/pest tests/Feature/Documents/OfficeTextTest.php --filter='reading stops once the text passes the cap'`
- Exit code with the mutation: 1 (FAILED, as expected)

```
   FAIL  Tests\Feature\Documents\OfficeTextTest
  ⨯ reading stops once the text passes the cap: the caller sees more than 60,000 characters, not the whole file  0.54s
   FAILED  Tests\Feature\Documents\OfficeTextTest > reading stops once the text passes the cap: the caller sees more…
  Failed asserting that 99999 is less than 60200.
  ➜  55▕     expect(mb_strlen($text))->toBeGreaterThan(60_000)->toBeLessThan(60_200)
  Tests:    1 failed (2 assertions)
```

- Reverted: `git checkout -- api/app/Domain/Platform/Documents/OfficeText.php`; `git status --short -- <file>` after: `(clean)`

### WF8 — W1: no limit on slides or sheets

- File: `api/app/Domain/Platform/Documents/OfficeText.php`
- Command (in `api/`): `php vendor/bin/pest tests/Feature/Documents/OfficeTextTest.php --filter='XML nested deeper'`
- Exit code with the mutation: 1 (FAILED, as expected)

```
   FAIL  Tests\Feature\Documents\OfficeTextTest
  ⨯ XML nested deeper than 64 levels, malformed XML and too many sheets are refused; 60 levels are read          0.54s
   FAILED  Tests\Feature\Documents\OfficeTextTest > XML nested deeper than 64 levels, malformed XML and too many she…
  Failed asserting that 'Sheet: A\n
    104▕         ->and(OfficeText::extract(DOCX_T, wordDocument([], [], '<w:document '.W_NS.'><w:body><w:p>'), 60_000))->toBeNull();
    107▕     expect(OfficeText::extract(XLSX_T, workbook(['A' => [['a']], 'B' => [['b']]]), 60_000))->not->toBeNull()
  ➜ 108▕         ->and(OfficeText::extract(XLSX_T, workbook(['A' => [['a']], 'B' => [['b']], 'C' => [['c']]]), 60_000))->toBeNull();
  Tests:    1 failed (5 assertions)
```

- Reverted: `git checkout -- api/app/Domain/Platform/Documents/OfficeText.php`; `git status --short -- <file>` after: `(clean)`

### WF9 — W1: Word and PowerPoint not marked readable (Ask Sícala, Discuss)

- File: `api/app/Domain/Slate/Http/Resources/DocumentResource.php`
- Command (in `api/`): `php vendor/bin/pest tests/Feature/Documents/ProjectDocumentsTest.php --filter='W1: Word, PowerPoint'`
- Exit code with the mutation: 1 (FAILED, as expected)

```
   FAIL  Tests\Feature\Documents\ProjectDocumentsTest
  ⨯ W1: Word, PowerPoint, Excel, CSV, PDF and images are marked readable by Sícala ("Ask Sícala", Discuss); Key… 0.61s
   FAILED  Tests\Feature\Documents\ProjectDocumentsTest > W1: Word, PowerPoint, Excel, CSV, PDF and images are marke…
  Failed asserting that two arrays are identical.
  ➜  92▕     expect(array_map($readable, ['pdf', 'image', 'word', 'slides', 'sheet', 'csv']))->toBe([true, true, true, true, true, true])
     93▕         ->and($readable('keynote'))->toBeFalse()
     94▕         ->and($readable('file'))->toBeFalse()
     95▕         ->and($readable('pdf', true))->toBeFalse();
  Tests:    1 failed (1 assertions)
```

- Reverted: `git checkout -- api/app/Domain/Slate/Http/Resources/DocumentResource.php`; `git status --short -- <file>` after: `(clean)`

### WF10 — W1: Word and PowerPoint not sent to the model

- File: `api/app/Domain/Sicala/Services/DocumentBlocks.php`
- Command (in `api/`): `php vendor/bin/pest tests/Feature/Documents/DocumentBlocksTest.php --filter='W1: Word, PowerPoint and Excel are sent'`
- Exit code with the mutation: 1 (FAILED, as expected)

```
   FAIL  Tests\Feature\Documents\DocumentBlocksTest
  ⨯ W1: Word, PowerPoint and Excel are sent as text blocks after "Attached document: <name>"                           0.66s
   FAILED  Tests\Feature\Documents\DocumentBlocksTest > W1: Word, PowerPoint and Excel are sent as text blocks after<name>…
  Failed asserting that two arrays are identical.
  ➜ 118▕     expect($s['sent'])->toBe(['script.docx', 'deck.pptx', 'budget.xlsx'])
    119▕         ->and($s['blocks'])->toBe([
  Tests:    1 failed (4 assertions)
```

- Reverted: `git checkout -- api/app/Domain/Sicala/Services/DocumentBlocks.php`; `git status --short -- <file>` after: `(clean)`

### WF11 — W1: an unreadable Office file reported as a type Sícala cannot read

- File: `api/app/Domain/Sicala/Services/DocumentBlocks.php`
- Command (in `api/`): `php vendor/bin/pest tests/Feature/Documents/DocumentBlocksTest.php --filter='W1: an Office file over'`
- Exit code with the mutation: 1 (FAILED, as expected)

```
   FAIL  Tests\Feature\Documents\DocumentBlocksTest
  ⨯ W1: an Office file over 60,000 characters is skipped, never cut; one that cannot be read is "unreadable" an… 0.65s
   FAILED  Tests\Feature\Documents\DocumentBlocksTest > W1: an Office file over 60,000 characters is skipped, never…
  Failed asserting that two arrays are identical.
    136▕     expect($s['sent'])->toBe(['fits.docx'])
  ➜ 137▕         ->and($s['skipped'])->toBe(['long.docx' => 'too_large', 'trap.docx' => 'unreadable'])
    138▕         ->and(mb_strlen(is_string($s['blocks'][1]['text'] ?? null) ? $s['blocks'][1]['text'] : ''))->toBe(60_000)
    139▕         ->and(app(Files::class)->documentBytes($bomb))->not->toBeNull();
  Tests:    1 failed (5 assertions)
```

- Reverted: `git checkout -- api/app/Domain/Sicala/Services/DocumentBlocks.php`; `git status --short -- <file>` after: `(clean)`

### WF12 — W2: the cover strip has a hard lower edge (mask removed)

- File: `web/src/doors/slate/ProjectCard.vue`
- Command (in `web/`): `bash -lc "source ~/.nvm/nvm.sh >/dev/null && nvm use >/dev/null && npm run e2e -- e2e/slate-documents.spec.ts --project=desktop"`
- Exit code with the mutation: 1 (FAILED, as expected)

```
  ✓  1 [seed] › e2e/seed.setup.ts:6:1 › the e2e API reads no .env file: only the empty environment file and the variables set (189ms)
  ✓  2 [seed] › e2e/seed.setup.ts:13:1 › seed a fresh database with one owner per project and two companies each (4.6s)
  ✓  3 [setup] › e2e/auth.setup.ts:8:3 › sign in by code (desktop owner) (745ms)
  ✓  4 [setup] › e2e/auth.setup.ts:8:3 › sign in by code (phone owner) (1.4s)
  ✘  5 [desktop] › e2e/slate-documents.spec.ts:35:1 › documents: upload a PDF, an image and a CSV; open, discuss, auto-fill, a cover on the card; an external never sees Budget (22.1s)
    Error: expect(received).toMatch(expected)
    Expected pattern: /^linear-gradient\(/
    Received string:  "none"
    test-results/runs/2026-11-17T12-33-34-639Z/artifacts/slate-documents-documents--eb32c--external-never-sees-Budget-desktop/test-failed-1.png
  1 failed
  4 passed (35.5s)
```

- Reverted: `git checkout -- web/src/doors/slate/ProjectCard.vue`; `git status --short -- <file>` after: `(clean)`

### WF13 — W3: a touch or pen pauses the toasts

- File: `web/src/shared/design-system/PmToaster.vue`
- Command (in `web/`): `bash -lc "source ~/.nvm/nvm.sh >/dev/null && nvm use >/dev/null && npx vitest run src/shared/design-system/PmToaster.spec.ts"`
- Exit code with the mutation: 1 (FAILED, as expected)

```
 ❯ src/shared/design-system/PmToaster.spec.ts (4 tests | 1 failed) 74ms
     × never pauses for a touch or a pen 3ms
 Test Files  1 failed (1)
      Tests  1 failed | 3 passed (4)
⎯⎯⎯⎯⎯⎯⎯ Failed Tests 1 ⎯⎯⎯⎯⎯⎯⎯
 FAIL  src/shared/design-system/PmToaster.spec.ts > PmToast > never pauses for a touch or a pen
AssertionError: expected [ { id: 4, tone: 'ok', …(1) } ] to have a length of +0 but got 1
- Expected
+ Received
```

- Reverted: `git checkout -- web/src/shared/design-system/PmToaster.vue`; `git status --short -- <file>` after: `(clean)`

### WF14 — W3: the toast stack is not raised above the phone composer

- File: `web/src/shared/sicala/SicalaPanel.vue`
- Command (in `web/`): `bash -lc "source ~/.nvm/nvm.sh >/dev/null && nvm use >/dev/null && npm run e2e -- e2e/slate-documents.spec.ts --project=phone"`
- Exit code with the mutation: 1 (FAILED, as expected)

```
  ✓  1 [seed] › e2e/seed.setup.ts:6:1 › the e2e API reads no .env file: only the empty environment file and the variables set (194ms)
  ✓  2 [seed] › e2e/seed.setup.ts:13:1 › seed a fresh database with one owner per project and two companies each (4.6s)
  ✓  3 [setup] › e2e/auth.setup.ts:8:3 › sign in by code (desktop owner) (1.0s)
  ✓  4 [setup] › e2e/auth.setup.ts:8:3 › sign in by code (phone owner) (893ms)
  ✘  5 [phone] › e2e/slate-documents.spec.ts:35:1 › documents: upload a PDF, an image and a CSV; open, discuss, auto-fill, a cover on the card; an external never sees Budget (9.4s)
    Error: expect(received).toBe(expected) // Object.is equality
    Expected: true
    Received: false
    > 117 |     expect(stack && composer && stack.y + stack.height <= composer.y + 1).toBe(true)
    test-results/runs/2026-11-17T12-34-12-344Z/artifacts/slate-documents-documents--eb32c--external-never-sees-Budget-phone/test-failed-1.png
  1 failed
  4 passed (22.4s)
```

- Reverted: `git checkout -- web/src/shared/sicala/SicalaPanel.vue`; `git status --short -- <file>` after: `(clean)`

### WF15 — W3: a tap on a toast closes the phone panel again

- File: `web/src/shared/sicala/SicalaPanel.vue`
- Command (in `web/`): `bash -lc "source ~/.nvm/nvm.sh >/dev/null && nvm use >/dev/null && npm run e2e -- e2e/slate-documents.spec.ts --project=phone"`
- Exit code with the mutation: 1 (FAILED, as expected)

```
  ✓  1 [seed] › e2e/seed.setup.ts:6:1 › the e2e API reads no .env file: only the empty environment file and the variables set (173ms)
  ✓  2 [seed] › e2e/seed.setup.ts:13:1 › seed a fresh database with one owner per project and two companies each (4.5s)
  ✓  3 [setup] › e2e/auth.setup.ts:8:3 › sign in by code (desktop owner) (908ms)
  ✓  4 [setup] › e2e/auth.setup.ts:8:3 › sign in by code (phone owner) (1.4s)
  ✘  5 [phone] › e2e/slate-documents.spec.ts:35:1 › documents: upload a PDF, an image and a CSV; open, discuss, auto-fill, a cover on the card; an external never sees Budget (1.0m)
    Error: locator.click: Test timeout of 60000ms exceeded.
    test-results/runs/2026-11-17T12-34-35-528Z/artifacts/slate-documents-documents--eb32c--external-never-sees-Budget-phone/test-failed-1.png
  1 failed
  4 passed (1.2m)
```

- Reverted: `git checkout -- web/src/shared/sicala/SicalaPanel.vue`; `git status --short -- <file>` after: `(clean)`

## Re-walk fixes, at `87c97ef`

12 mutations of the re-walk fixes' rules (X1–X5). **12 of 12 made the named tests fail; all reverted clean.**

### RX1 — X4: a text document over the cap is dropped again (too_large), not cut

- File: `api/app/Domain/Sicala/Services/DocumentBlocks.php`
- Command (in `api/`): `php vendor/bin/pest tests/Feature/Documents/DocumentBlocksTest.php --filter='X4: a CSV of 200,000'`
- Exit code with the mutation: 1 (FAILED, as expected)

```
   FAIL  Tests\Feature\Documents\DocumentBlocksTest
  ⨯ X4: a CSV of 200,000 characters is sent whole; a longer one is sent cut, after a line saying so ("the first… 0.72s
   FAILED  Tests\Feature\Documents\DocumentBlocksTest > X4: a CSV of 200,000 characters is sent whole; a longer one…
  Failed asserting that two arrays are identical.
    105▕     expect($one['sent'])->toBe(['fits', 'sheet'])
    106▕         ->and(mb_strlen(is_string($one['blocks'][1]['text'] ?? null) ? $one['blocks'][1]['text'] : ''))->toBe(200_000)
    107▕         ->and($one['cut'])->toBe([])
    108▕         ->and($one['blocks'][3]['text'] ?? null)->toBe("Sheet: Budget\nItem\tAmount\nCast\t120000\nLocations\t45000")
  ➜ 109▕         ->and($cut['sent'])->toBe(['long'])
    110▕         ->and($cut['cut'])->toBe(['long' => [200_000, 200_001]])
    113▕         ->and(mb_strlen($text))->toBeLessThan(200_300);
  Tests:    1 failed (8 assertions)
```

- Reverted: `git checkout -- api/app/Domain/Sicala/Services/DocumentBlocks.php`; `git status --short -- <file>` after: `(clean)`

### RX2 — X4: the "first N of M" line for Sícala removed

- File: `api/app/Domain/Sicala/Services/DocumentBlocks.php`
- Command (in `api/`): `php vendor/bin/pest tests/Feature/Documents/SicalaDocumentsTest.php --filter='X4, X5'`
- Exit code with the mutation: 1 (FAILED, as expected)

```
   FAIL  Tests\Feature\Documents\SicalaDocumentsTest
  ⨯ X4, X5: a long text document is sent in part and both Sícala and the person are told "the first N of M"; a…  0.74s
   FAILED  Tests\Feature\Documents\SicalaDocumentsTest > X4, X5: a long text document is sent in part and both Sícal…
  Failed asserting that two arrays are identical.
  ➜ 176▕         ->and(sentTexts($fake))->toBe([
  Tests:    1 failed (11 assertions)
```

- Reverted: `git checkout -- api/app/Domain/Sicala/Services/DocumentBlocks.php`; `git status --short -- <file>` after: `(clean)`

### RX3 — X4: no total of text characters a turn

- File: `api/app/Domain/Sicala/Services/DocumentBlocks.php`
- Command (in `api/`): `php vendor/bin/pest tests/Feature/Documents/DocumentBlocksTest.php --filter='X4: a Word file over 200,000'`
- Exit code with the mutation: 1 (FAILED, as expected)

```
   FAIL  Tests\Feature\Documents\DocumentBlocksTest
  ⨯ X4: a Word file over 200,000 characters is sent cut; the turn holds 400,000 characters of text in all; one…  0.69s
   FAILED  Tests\Feature\Documents\DocumentBlocksTest > X4: a Word file over 200,000 characters is sent cut; the tur…
  Failed asserting that two arrays are identical.
  ➜ 155▕     expect($s['sent'])->toBe(['feature.docx', 'second.docx'])
    156▕         ->and($s['cut'])->toBe(['feature.docx' => [200_000, 210_001]])
    157▕         ->and($s['skipped'])->toBe(['third.docx' => 'over_turn_budget', 'trap.docx' => 'unreadable'])
    158▕         ->and(app(Files::class)->documentBytes($bomb))->not->toBeNull();
  Tests:    1 failed (5 assertions)
```

- Reverted: `git checkout -- api/app/Domain/Sicala/Services/DocumentBlocks.php`; `git status --short -- <file>` after: `(clean)`

### RX4 — X4: OfficeText no longer counts what it leaves out (no "of M")

- File: `api/app/Domain/Platform/Documents/OfficeText.php`
- Command (in `api/`): `php vendor/bin/pest tests/Feature/Documents/OfficeTextTest.php --filter='X4: only the first characters'`
- Exit code with the mutation: 1 (FAILED, as expected)

```
   FAIL  Tests\Feature\Documents\OfficeTextTest
  ⨯ X4: only the first characters up to the cap are kept; the rest is counted, so the caller can say "the first… 0.55s
   FAILED  Tests\Feature\Documents\OfficeTextTest > X4: only the first characters up to the cap are kept; the rest i…
  Failed asserting that 60000 is identical to 100999.
     59▕     expect($long?->chars())->toBe(60_000)
  ➜  60▕         ->and($long?->totalChars)->toBe(100_999)
     61▕         ->and($long?->cut())->toBeTrue()
     62▕         ->and($short?->chars())->toBe(59_999)
     63▕         ->and($short?->cut())->toBeFalse()
     64▕         ->and($exact?->chars())->toBe(60_000)
  Tests:    1 failed (2 assertions)
```

- Reverted: `git checkout -- api/app/Domain/Platform/Documents/OfficeText.php`; `git status --short -- <file>` after: `(clean)`

### RX5 — X2: the count limit reported as a size reason again

- File: `api/app/Domain/Sicala/Services/DocumentBlocks.php`
- Command (in `api/`): `php vendor/bin/pest tests/Feature/Documents/DocumentBlocksTest.php --filter='five documents a turn'`
- Exit code with the mutation: 1 (FAILED, as expected)

```
   FAIL  Tests\Feature\Documents\DocumentBlocksTest
  ⨯ five documents a turn: the sixth is "over_block_limit", not a size reason (X2); three for auto-fill          0.63s
   FAILED  Tests\Feature\Documents\DocumentBlocksTest > five documents a turn: the sixth is "over_block_limit", not…
  Failed asserting that two arrays are identical.
     90▕     expect(selection($six)['sent'])->toBe(['d1', 'd2', 'd3', 'd4', 'd5'])
  ➜  91▕         ->and(selection($six)['skipped'])->toBe(['d6' => 'over_block_limit'])
     92▕         ->and(selection($six, 3)['sent'])->toBe(['d1', 'd2', 'd3'])
     93▕         ->and(selection($six, 3)['skipped'])->toBe(['d4' => 'over_block_limit', 'd5' => 'over_block_limit', 'd6' => 'over_block_limit']);
  Tests:    1 failed (3 assertions)
```

- Reverted: `git checkout -- api/app/Domain/Sicala/Services/DocumentBlocks.php`; `git status --short -- <file>` after: `(clean)`

### RX6 — X2: auto-fill does not name its own three-at-a-time limit

- File: `api/app/Domain/Slate/Services/Autofill.php`
- Command (in `api/`): `php vendor/bin/pest tests/Feature/Documents/AutofillTest.php --filter='X2:'`
- Exit code with the mutation: 1 (FAILED, as expected)

```
   FAIL  Tests\Feature\Documents\AutofillTest
  ⨯ X2: Pedram's re-walk set (a PPTX deck, a script PDF, two DOCX, a bible PDF, an XLSX): the three read are na… 0.82s
   FAILED  Tests\Feature\Documents\AutofillTest > X2: Pedram's re-walk set (a PPTX deck, a script PDF, two DOCX, a b…
  Failed asserting that two arrays are identical.
    112▕     expect(array_column((array) $result->json('data.read'), 'name'))->toBe(['deck.pptx', 'script-episode-1.pdf', 'series-bible.docx'])
    113▕         ->and(array_column((array) $result->json('data.skipped'), 'name'))->toBe(['script-episode-1.docx', 'bible.pdf', 'budget.xlsx'])
  ➜ 114▕         ->and(array_column((array) $result->json('data.skipped'), 'reason'))->toBe(['autofill_limit', 'autofill_limit', 'autofill_limit']);
  Tests:    1 failed (17 assertions)
```

- Reverted: `git checkout -- api/app/Domain/Slate/Services/Autofill.php`; `git status --short -- <file>` after: `(clean)`

### RX7 — X3: a suggestion repeating an earlier field is kept

- File: `api/app/Domain/Slate/Services/Autofill.php`
- Command (in `api/`): `php vendor/bin/pest tests/Feature/Documents/AutofillTest.php --filter='X3:'`
- Exit code with the mutation: 1 (FAILED, as expected)

```
   FAIL  Tests\Feature\Documents\AutofillTest
  ⨯ X3: the prompt forbids the same text in two fields and asks for empty fields when the documents are silent;… 0.74s
   FAILED  Tests\Feature\Documents\AutofillTest > X3: the prompt forbids the same text in two fields and asks for em…
  Failed asserting that two arrays are identical.
  ➜ 136▕     expect($fields)->toBe(['tagline' => 'One night.', 'participants' => $sentence])
  Tests:    1 failed (7 assertions)
```

- Reverted: `git checkout -- api/app/Domain/Slate/Services/Autofill.php`; `git status --short -- <file>` after: `(clean)`

### RX8 — X3: the prompt no longer forbids the same text in two fields

- File: `api/app/Domain/Slate/Services/Autofill.php`
- Command (in `api/`): `php vendor/bin/pest tests/Feature/Documents/AutofillTest.php --filter='X3:'`
- Exit code with the mutation: 1 (FAILED, as expected)

```
   FAIL  Tests\Feature\Documents\AutofillTest
  ⨯ X3: the prompt forbids the same text in two fields and asks for empty fields when the documents are silent;… 0.71s
   FAILED  Tests\Feature\Documents\AutofillTest > X3: the prompt forbids the same text in two fields and asks for em…
  Expected: You read documents about a film or television project and fill its one-pager.\n
    136▕     expect($fields)->toBe(['tagline' => 'One night.', 'participants' => $sentence])
  Tests:    1 failed (8 assertions)
```

- Reverted: `git checkout -- api/app/Domain/Slate/Services/Autofill.php`; `git status --short -- <file>` after: `(clean)`

### RX9 — X5: the page limit back to 100

- File: `api/config/prodmee/sicala.php`
- Command (in `api/`): `php vendor/bin/pest tests/Feature/Documents/DocumentBlocksTest.php --filter='X5:'`
- Exit code with the mutation: 1 (FAILED, as expected)

```
   FAIL  Tests\Feature\Documents\DocumentBlocksTest
  ⨯ X5: 120 PDF pages are sent, 121 are not and say so (pages and the limit); an unknown page count takes the w… 0.63s
   FAILED  Tests\Feature\Documents\DocumentBlocksTest > X5: 120 PDF pages are sent, 121 are not and say so (pages an…
  Failed asserting that two arrays are identical.
  ➜  69▕     expect(selection([factsWith($pdf, ['pages' => 120, 'originalName' => 'feature'])])['sent'])->toBe(['feature'])
     70▕         ->and($more['skipped'])->toBe(['more' => 'too_many_pages'])
     71▕         ->and($more['pages'])->toBe(['more' => [121, 120]])
  Tests:    1 failed (2 assertions)
```

- Reverted: `git checkout -- api/config/prodmee/sicala.php`; `git status --short -- <file>` after: `(clean)`

### RX10 — X5: the page notice without the pages and the limit

- File: `api/app/Domain/Sicala/Services/DocumentBlocks.php`
- Command (in `api/`): `php vendor/bin/pest tests/Feature/Documents/DocumentBlocksTest.php --filter='X5:'`
- Exit code with the mutation: 1 (FAILED, as expected)

```
   FAIL  Tests\Feature\Documents\DocumentBlocksTest
  ⨯ X5: 120 PDF pages are sent, 121 are not and say so (pages and the limit); an unknown page count takes the w… 0.64s
   FAILED  Tests\Feature\Documents\DocumentBlocksTest > X5: 120 PDF pages are sent, 121 are not and say so (pages an…
  Failed asserting that two arrays are identical.
     69▕     expect(selection([factsWith($pdf, ['pages' => 120, 'originalName' => 'feature'])])['sent'])->toBe(['feature'])
     70▕         ->and($more['skipped'])->toBe(['more' => 'too_many_pages'])
  ➜  71▕         ->and($more['pages'])->toBe(['more' => [121, 120]])
  Tests:    1 failed (4 assertions)
```

- Reverted: `git checkout -- api/app/Domain/Sicala/Services/DocumentBlocks.php`; `git status --short -- <file>` after: `(clean)`

### RX11 — X1: the "Suggested by Sícala" tag not shown

- File: `web/src/shared/design-system/PmField.vue`
- Command (in `web/`): `bash -lc "source ~/.nvm/nvm.sh >/dev/null && nvm use >/dev/null && npx vitest run src/doors/slate/useSuggestions.spec.ts"`
- Exit code with the mutation: 1 (FAILED, as expected)

```
 ❯ src/doors/slate/useSuggestions.spec.ts (2 tests | 1 failed) 18ms
     × shows the tag, describes the control with it, and marks the field (not by colour alone) 16ms
 Test Files  1 failed (1)
      Tests  1 failed | 1 passed (2)
⎯⎯⎯⎯⎯⎯⎯ Failed Tests 1 ⎯⎯⎯⎯⎯⎯⎯
 FAIL  src/doors/slate/useSuggestions.spec.ts > PmField suggested > shows the tag, describes the control with it, and marks the field (not by colour alone)
Error: Unable to get [data-test="field-suggested"] within: <div data-v-a3e374aa="" class="pm-field pm-field--suggested" data-suggested=""><label data-v-a3e374aa="" class="pm-field__label" for="pm-field-v-0">Tagline</label><input data-v-00a06091="" id="pm-field-v-0" class="pm-control" type="text" aria-describedby="pm-field-v-0-suggested">
     39|     expect(tag.text()).toBe('Suggested by Sícala')
     40|     expect(input.attributes('aria-describedby')).toBe(tag.attributes('…
```

- Reverted: `git checkout -- web/src/shared/design-system/PmField.vue`; `git status --short -- <file>` after: `(clean)`

### RX12 — X1: editing a field does not clear the mark

- File: `web/src/doors/slate/useSuggestions.ts`
- Command (in `web/`): `bash -lc "source ~/.nvm/nvm.sh >/dev/null && nvm use >/dev/null && npx vitest run src/doors/slate/useSuggestions.spec.ts"`
- Exit code with the mutation: 1 (FAILED, as expected)

```
 ❯ src/doors/slate/useSuggestions.spec.ts (2 tests | 1 failed) 55ms
     × marks a suggested value, and clears it when the field is edited or on save 3ms
 Test Files  1 failed (1)
      Tests  1 failed | 1 passed (2)
⎯⎯⎯⎯⎯⎯⎯ Failed Tests 1 ⎯⎯⎯⎯⎯⎯⎯
 FAIL  src/doors/slate/useSuggestions.spec.ts > useSuggestions > marks a suggested value, and clears it when the field is edited or on save
AssertionError: expected true to be false // Object.is equality
- Expected
+ Received
     23|     expect(s.is('tagline')).toBe(false)
     24|     expect(s.is('packaging')).toBe(true)
```

- Reverted: `git checkout -- web/src/doors/slate/useSuggestions.ts`; `git status --short -- <file>` after: `(clean)`

## CI fixes (the red run at `4df9f1b`)

### CF1: the guard no longer loads the company before a page (`ebed584` reverted in `web/src/router/index.ts`)

- Mutation: `if (!company.loaded) await company.load()` → `void company`
- Commands (in `web/`): `npx vitest run src/router/router.spec.ts`; `npm run e2e -- e2e/slate-documents.spec.ts --project=desktop`
- Exit codes with the mutation: 1 and 1 (FAILED, as expected)

```
 ❯ src/router/router.spec.ts (8 tests | 2 failed) 658ms
     × chooses a signed-in person's only company before the page loads, when none is stored 60ms
     × keeps a stored company and does not ask for the list again on the next page 48ms
⎯⎯⎯⎯⎯⎯⎯ Failed Tests 2 ⎯⎯⎯⎯⎯⎯⎯
 FAIL  src/router/router.spec.ts > the route guard > chooses a signed-in person's only company before the page loads, when none is stored
AssertionError: expected null to be '0192f0c8-0000-7000-8000-00000000000a' // Object.is equality
- Expected:
 FAIL  src/router/router.spec.ts > the route guard > keeps a stored company and does not ask for the list again on the next page
AssertionError: expected "vi.fn()" to be called 1 times, but got 0 times
 Test Files  1 failed (1)
      Tests  2 failed | 6 passed (8)
  ✓  1 [seed] › e2e/seed.setup.ts:6:1 › the e2e API reads no .env file: only the empty environment file and the variables set (175ms)
  ✓  2 [seed] › e2e/seed.setup.ts:13:1 › seed a fresh database with one owner per project and two companies each (4.7s)
  ✓  3 [setup] › e2e/auth.setup.ts:8:3 › sign in by code (desktop owner) (680ms)
  ✓  4 [setup] › e2e/auth.setup.ts:8:3 › sign in by code (phone owner) (1.4s)
  ✘  5 [desktop] › e2e/slate-documents.spec.ts:35:1 › documents: upload a PDF, an image and a CSV; open, discuss, auto-fill, a cover on the card; an external never sees Budget (34.0s)
    Error: expect(locator).toContainText(expected) failed
    Expected substring: "one-pager.pdf"
    Error: element(s) not found
    > 202 |   await expect(theirDocs.getByTestId('documents-scripts')).toContainText('one-pager.pdf')
    test-results/runs/2026-11-18T00-30-30-064Z/artifacts/slate-documents-documents--eb32c--external-never-sees-Budget-desktop/test-failed-1.png
    test-results/runs/2026-11-18T00-30-30-064Z/artifacts/slate-documents-documents--eb32c--external-never-sees-Budget-desktop/test-failed-2.png
  1 failed
  4 passed (47.5s)
e2e: exit 1; full output, results and failure traces in web/test-results/runs/2026-11-18T00-30-30-064Z
```

- Reverted: `git checkout -- web/src/router/index.ts`; `git status --short` after: (clean)

### CF2: a session end no longer forgets the company store (`78a6912` reverted in `web/src/shared/auth/authStore.ts`)

- Mutation: `useCompanyStore().reset()` → `void useCompanyStore`
- Command (in `web/`): `npx vitest run src/router/router.spec.ts`
- Exit code with the mutation: 1 (FAILED, as expected): person B's page still had person A's company.

```
 ❯ src/router/router.spec.ts (9 tests | 1 failed) 598ms
     × after a session ends with a 401, the next person's first page carries their own company 3ms
⎯⎯⎯⎯⎯⎯⎯ Failed Tests 1 ⎯⎯⎯⎯⎯⎯⎯
 FAIL  src/router/router.spec.ts > the route guard > after a session ends with a 401, the next person's first page carries their own company
AssertionError: expected '0192f0c8-0000-7000-8000-00000000000a' to be '0192f0c8-0000-7000-8000-00000000000c' // Object.is equality
Expected: "0192f0c8-0000-7000-8000-00000000000c"
 Test Files  1 failed (1)
      Tests  1 failed | 8 passed (9)
```

- Reverted: `git checkout -- web/src/shared/auth/authStore.ts`; `git status --short` after: (clean)

