# P2-04 break-reverts

Status: run 2026-11-18 by Claude Code at `79bbe6f` (clean tree) · Branch `chunk/p2-04-sales-share`, not pushed.

How each was run (`br-p204.py`, the P2-03 pattern):
- one mutation applied to the committed code;
- the named tests run;
- the exit code and the test runner's result lines kept verbatim;
- the file restored with `git checkout -- <file>`, and `git status --short` checked clean.

Mutations 1–12 are the plan's list (P2-04-06-plan.md, "Break-reverts (A, planned)"). BR13–BR18 cover
the conditions: C1 (BR13), C2 (BR14), DA-T14's list (BR15), C3 (BR16, BR17) and QA8 (BR18).

**Result: 18 mutations, all 18 made the named tests fail, and all 18 reverted clean.**

Two notes on how they failed:
- **BR12** expected 403 and got 404. With the 403 gone, the member's showcase was created with a
  project they do not see; the controller's re-read of it (their own list, DA-T14) then found no
  such showcase. The test caught the mutation; the 404 is that second guard.
- **BR17** failed with a TypeError: with the guard loading the company list on a public page, it
  called `v1MeCompanies`, which that test does not stub. The test asserts the call never happens,
  and a call is what broke it.

### BR1 — DA-T10: the client audience gets the budget collection

- File: `api/app/Domain/Slate/Services/ProjectAccess.php`
- Command (in `api/`): `PRODMEE_ENVIRONMENT_FILE=tests/environment.empty php vendor/bin/pest tests/Feature/Sales/PublicPagesTest.php --filter='C1, QA5, DA-T9'`
- Exit code with the mutation: 1 (FAILED, as expected)

```
   FAIL  Tests\Feature\Sales\PublicPagesTest
  ⨯ C1, QA5, DA-T9: documents only when shared, Pitch deck and Files only, never a partner upload; each by a 60… 0.87s
   FAILED  Tests\Feature\Sales\PublicPagesTest > C1, QA5, DA-T9: documents only when shared, Pitch deck and Files on…
  Failed asserting that two arrays are identical.
  ➜  63▕     expect(array_column((array) $page->json('data.documents'), 'id'))->toBe([$deck->id, $general->id])
     64▕         ->and(array_keys((array) $page->json('data.documents.0')))->toBe(['id', 'name', 'kind', 'pages', 'size'])
     65▕         ->and($page->json('data.documents.0.name'))->toBe('Deck.pdf')
     66▕         ->and($page->json('data.documents.0.kind'))->toBe('pdf');
  Tests:    1 failed (14 assertions)
```

- Reverted: `git checkout -- api/app/Domain/Slate/Services/ProjectAccess.php`; `git status --short -- <file>` after: `(clean)`

### BR2 — `stage` added to PublicProjectResource

- File: `api/app/Domain/Slate/Http/Resources/PublicProjectResource.php`
- Command (in `api/`): `PRODMEE_ENVIRONMENT_FILE=tests/environment.empty php vendor/bin/pest tests/Feature/Sales/PublicPagesTest.php --filter='D-A1'`
- Exit code with the mutation: 1 (FAILED, as expected)

```
   FAIL  Tests\Feature\Sales\PublicPagesTest
  ⨯ D-A1, DA-T10: the page has exactly the allowlisted keys; no stage, origin, budget, notes or people           0.61s
   FAILED  Tests\Feature\Sales\PublicPagesTest > D-A1, DA-T10: the page has exactly the allowlisted keys; no stage,…
  Failed asserting that two arrays are identical.
  ➜  34▕     expect(array_keys((array) $r->json('data')))->toBe(PUBLIC_PROJECT_KEYS)
     35▕         ->and($r->json('data.title'))->toBe('Costa Norte')
     36▕         ->and($r->json('data.format'))->toBe(['code' => 'series', 'name' => null])
     37▕         ->and($r->json('data.company'))->toBe(['name' => 'Gullio Films', 'logo' => null])
     38▕         ->and($r->json('data.documents'))->toBe([]);
  Tests:    1 failed (2 assertions)
```

- Reverted: `git checkout -- api/app/Domain/Slate/Http/Resources/PublicProjectResource.php`; `git status --short -- <file>` after: `(clean)`

### BR3 — share tokens looked up by plain value

- File: `api/app/Domain/Slate/Services/PublicPages.php`
- Command (in `api/`): `PRODMEE_ENVIRONMENT_FILE=tests/environment.empty php vendor/bin/pest tests/Feature/Sales/PublicLookupTest.php --filter='a live link is found'`
- Exit code with the mutation: 1 (FAILED, as expected)

```
   FAIL  Tests\Feature\Sales\PublicLookupTest
  ⨯ a live link is found by its token in any company; its stored row never holds the token                       0.60s
   FAILED  Tests\Feature\Sales\PublicLookupTest > a live link is found by its token in any company; its stored row n…
  Failed asserting that null is identical to '01a1ecb4-b199-73ff-b7d3-352da248ded4'.
  ➜  17▕     expect(app(PublicPages::class)->shareLink($token)?->id)->toBe($link->id)
     18▕         ->and(DB::table('project_share_links')->where('id', $link->id)->value('token_hash'))->toBe(hash('sha256', $token))
  Tests:    1 failed (1 assertions)
```

- Reverted: `git checkout -- api/app/Domain/Slate/Services/PublicPages.php`; `git status --short -- <file>` after: `(clean)`

### BR4 — the revoked and expired checks skipped

- File: `api/app/Domain/Slate/Services/PublicPages.php`
- Command (in `api/`): `PRODMEE_ENVIRONMENT_FILE=tests/environment.empty php vendor/bin/pest tests/Feature/Sales/PublicPagesTest.php --filter='D-A4'`
- Exit code with the mutation: 1 (FAILED, as expected)

```
   FAIL  Tests\Feature\Sales\PublicPagesTest
  ⨯ D-A4, QA10: unknown, malformed, revoked, expired, archived and suspended all give the same 404               0.63s
   FAILED  Tests\Feature\Sales\PublicPagesTest > D-A4, QA10: unknown, malformed, revoked, expired, archived and susp…
  Expected response status code [404] but received 200.
Failed asserting that 200 is identical to 404.
     92▕         ->and($bodies[0])->toBe(['error' => ['code' => 'link_unavailable', 'message' => 'This link is no longer available.']]);
  Tests:    1 failed (3 assertions)
```

- Reverted: `git checkout -- api/app/Domain/Slate/Services/PublicPages.php`; `git status --short -- <file>` after: `(clean)`

### BR5 — a member sees every pitch

- File: `api/app/Domain/Slate/Services/Sales.php`
- Command (in `api/`): `PRODMEE_ENVIRONMENT_FILE=tests/environment.empty php vendor/bin/pest tests/Feature/Sales/SalesApiTest.php --filter='QA2'`
- Exit code with the mutation: 1 (FAILED, as expected)

```
   FAIL  Tests\Feature\Sales\SalesApiTest
  ⨯ QA2: owners see every pitch; a member only the pitches of projects they are on; a buyer counts only those    0.64s
   FAILED  Tests\Feature\Sales\SalesApiTest > QA2: owners see every pitch; a member only the pitches of projects the…
  Failed asserting that two arrays are identical.
  ➜  55▕         ->and(pitchIds($mh))->toBe([$s['p1']->id])
     56▕         ->and(pitchIds($mh, '?filter[buyer]='.$s['netflix']->id))->toBe([$s['p1']->id]);
  Tests:    1 failed (4 assertions)
```

- Reverted: `git checkout -- api/app/Domain/Slate/Services/Sales.php`; `git status --short -- <file>` after: `(clean)`

### BR6 — a partner company lists pitches (the company scope and the project rule dropped)

- File: `api/app/Domain/Slate/Services/Sales.php`
- Command (in `api/`): `PRODMEE_ENVIRONMENT_FILE=tests/environment.empty php vendor/bin/pest tests/Feature/Sales/SalesApiTest.php --filter='D-A6'`
- Exit code with the mutation: 1 (FAILED, as expected)

```
   FAIL  Tests\Feature\Sales\SalesApiTest
  ⨯ D-A6: an external and a partner company get nothing of buyers or pitches                                     0.64s
   FAILED  Tests\Feature\Sales\SalesApiTest > D-A6: an external and a partner company get nothing of buyers or pitch…
  Failed asserting that two arrays are identical.
  ➜  84▕     expect(getJson('/api/v1/pitches', $bh)->assertOk()->json('data'))->toBe([])
     85▕         ->and(getJson('/api/v1/buyers', $bh)->assertOk()->json('data'))->toBe([]);
  Tests:    1 failed (5 assertions)
```

- Reverted: `git checkout -- api/app/Domain/Slate/Services/Sales.php`; `git status --short -- <file>` after: `(clean)`

### BR7 — the public-share limiter removed

- File: `api/routes/api.php`
- Command (in `api/`): `PRODMEE_ENVIRONMENT_FILE=tests/environment.empty php vendor/bin/pest tests/Feature/Sales/PublicPagesTest.php --filter='DA-T7'`
- Exit code with the mutation: 1 (FAILED, as expected)

```
   FAIL  Tests\Feature\Sales\PublicPagesTest
  ⨯ DA-T7: the 61st request in a minute from one IP is 429; so is the 21st miss in 10 minutes                    0.81s
   FAILED  Tests\Feature\Sales\PublicPagesTest > DA-T7: the 61st request in a minute from one IP is 429; so is the 2…
  Expected response status code [429] but received 200.
Failed asserting that 200 is identical to 429.
  Tests:    1 failed (63 assertions)
```

- Reverted: `git checkout -- api/routes/api.php`; `git status --short -- <file>` after: `(clean)`

### BR8 — a write allowed inside S8

- File: `api/app/Support/Tenancy/CompanyBuilder.php`
- Command (in `api/`): `PRODMEE_ENVIRONMENT_FILE=tests/environment.empty php vendor/bin/pest tests/Feature/Sales/PublicSetterTest.php tests/Feature/Sales/PublicPagesTest.php --filter='every write is refused|S8:'`
- Exit code with the mutation: 1 (FAILED, as expected)

```
   FAIL  Tests\Feature\Sales\PublicSetterTest
  ⨯ every write is refused inside S8: create, save, update, increment, delete, soft and force delete, insert wi… 0.60s
  ⨯ every write is refused inside S8: create, save, update, increment, delete, soft and force delete, insert wi… 0.02s
  ⨯ every write is refused inside S8: create, save, update, increment, delete, soft and force delete, insert wi… 0.02s
  ⨯ every write is refused inside S8: create, save, update, increment, delete, soft and force delete, insert wi… 0.02s
  ⨯ every write is refused inside S8: create, save, update, increment, delete, soft and force delete, insert wi… 0.02s
  ⨯ every write is refused inside S8: create, save, update, increment, delete, soft and force delete, insert wi… 0.02s
  ⨯ every write is refused inside S8: create, save, update, increment, delete, soft and force delete, insert wi… 0.02s
  ⨯ every write is refused inside S8: create, save, update, increment, delete, soft and force delete, insert wi… 0.02s
   FAIL  Tests\Feature\Sales\PublicPagesTest
  ⨯ S8: the page is read with no person and every write refused; the view is counted after it                    0.02s
   FAILED  Tests\Feature\Sales\PublicSetterTest > every write is refused inside S8: create, save, update, increment,…
     44▕     expect(inCompany($acme, fn () => Buyer::query()->withTrashed()->pluck('platform')->all()))->toBe(['Netflix']);
   FAILED  Tests\Feature\Sales\PublicSetterTest > every write is refused inside S8: create, save, update, increment,…
     44▕     expect(inCompany($acme, fn () => Buyer::query()->withTrashed()->pluck('platform')->all()))->toBe(['Netflix']);
   FAILED  Tests\Feature\Sales\PublicSetterTest > every write is refused inside S8: create, save, update, increment,…
     44▕     expect(inCompany($acme, fn () => Buyer::query()->withTrashed()->pluck('platform')->all()))->toBe(['Netflix']);
   FAILED  Tests\Feature\Sales\PublicSetterTest > every write is refused inside S8: create, save, update, increment,…
  Failed asserting that an instance of class Illuminate\Database\QueryException is an instance of class App\Support\Tenancy\CompanyMismatch.
     44▕     expect(inCompany($acme, fn () => Buyer::query()->withTrashed()->pluck('platform')->all()))->toBe(['Netflix']);
   FAILED  Tests\Feature\Sales\PublicSetterTest > every write is refused inside S8: create, save, update, increment,…
     44▕     expect(inCompany($acme, fn () => Buyer::query()->withTrashed()->pluck('platform')->all()))->toBe(['Netflix']);
   FAILED  Tests\Feature\Sales\PublicSetterTest > every write is refused inside S8: create, save, update, increment,…
     44▕     expect(inCompany($acme, fn () => Buyer::query()->withTrashed()->pluck('platform')->all()))->toBe(['Netflix']);
   FAILED  Tests\Feature\Sales\PublicSetterTest > every write is refused inside S8: create, save, update, increment,…
     44▕     expect(inCompany($acme, fn () => Buyer::query()->withTrashed()->pluck('platform')->all()))->toBe(['Netflix']);
   FAILED  Tests\Feature\Sales\PublicSetterTest > every write is refused inside S8: create, save, update, increment,…
     44▕     expect(inCompany($acme, fn () => Buyer::query()->withTrashed()->pluck('platform')->all()))->toBe(['Netflix']);
   FAILED  Tests\Feature\Sales\PublicPagesTest > S8: the page is read with no person and every write refused; the vi…
  Tests:    9 failed (9 assertions)
```

- Reverted: `git checkout -- api/app/Support/Tenancy/CompanyBuilder.php`; `git status --short -- <file>` after: `(clean)`

### BR9 — a partner upload shown on the public page

- File: `api/app/Domain/Slate/Services/PublicPages.php`
- Command (in `api/`): `PRODMEE_ENVIRONMENT_FILE=tests/environment.empty php vendor/bin/pest tests/Feature/Sales/PublicPagesTest.php --filter='C1, QA5, DA-T9'`
- Exit code with the mutation: 1 (FAILED, as expected)

```
   FAIL  Tests\Feature\Sales\PublicPagesTest
  ⨯ C1, QA5, DA-T9: documents only when shared, Pitch deck and Files only, never a partner upload; each by a 60… 0.80s
   FAILED  Tests\Feature\Sales\PublicPagesTest > C1, QA5, DA-T9: documents only when shared, Pitch deck and Files on…
  Failed asserting that two arrays are identical.
  ➜  63▕     expect(array_column((array) $page->json('data.documents'), 'id'))->toBe([$deck->id, $general->id])
     64▕         ->and(array_keys((array) $page->json('data.documents.0')))->toBe(['id', 'name', 'kind', 'pages', 'size'])
     65▕         ->and($page->json('data.documents.0.name'))->toBe('Deck.pdf')
     66▕         ->and($page->json('data.documents.0.kind'))->toBe('pdf');
  Tests:    1 failed (14 assertions)
```

- Reverted: `git checkout -- api/app/Domain/Slate/Services/PublicPages.php`; `git status --short -- <file>` after: `(clean)`

### BR10 — a buyer with pitches can be deleted

- File: `api/app/Domain/Slate/Actions/ManageSales.php`
- Command (in `api/`): `PRODMEE_ENVIRONMENT_FILE=tests/environment.empty php vendor/bin/pest tests/Feature/Sales/SalesApiTest.php --filter='QA11'`
- Exit code with the mutation: 1 (FAILED, as expected)

```
   FAIL  Tests\Feature\Sales\SalesApiTest
  ⨯ QA11: only owners and admins delete a buyer, and not while it has pitches; deleted buyers are kept (soft) a… 0.69s
   FAILED  Tests\Feature\Sales\SalesApiTest > QA11: only owners and admins delete a buyer, and not while it has pitc…
  Expected response status code [409] but received 204.
Failed asserting that 204 is identical to 409.
  Tests:    1 failed (2 assertions)
```

- Reverted: `git checkout -- api/app/Domain/Slate/Actions/ManageSales.php`; `git status --short -- <file>` after: `(clean)`

### BR11 — X-Robots-Tag dropped

- File: `api/app/Domain/Slate/Http/Middleware/PublicPageHeaders.php`
- Command (in `api/`): `PRODMEE_ENVIRONMENT_FILE=tests/environment.empty php vendor/bin/pest tests/Feature/Sales/PublicPagesTest.php tests/Feature/Sales/PublicShowcaseTest.php --filter='DA-T8|D-A1'`
- Exit code with the mutation: 1 (FAILED, as expected)

```
   FAIL  Tests\Feature\Sales\PublicPagesTest
  ✓ D-A1, DA-T10: the page has exactly the allowlisted keys; no stage, origin, budget, notes or people           0.63s
  ⨯ DA-T8: every public answer, a 404 and a 429 included, is no-store and noindex                                0.03s
   FAIL  Tests\Feature\Sales\PublicShowcaseTest
  ⨯ D-A1: the showcase has exactly its keys; cards have exactly theirs; archived projects are left out           0.04s
   FAILED  Tests\Feature\Sales\PublicPagesTest > DA-T8: every public answer, a 404 and a 429 included, is no-store a…
  Failed asserting that null is identical to 'noindex, nofollow'.
  ➜ 130▕             ->and($r->headers->get('X-Robots-Tag'))->toBe('noindex, nofollow');
   FAILED  Tests\Feature\Sales\PublicShowcaseTest > D-A1: the showcase has exactly its keys; cards have exactly thei…
  Failed asserting that null is identical to 'noindex, nofollow'.
     31▕         ->and(array_column((array) $r->json('data.projects'), 'title'))->toBe(['Faro', 'Costa Norte'])
     32▕         ->and($r->json('data.company'))->toBe(['name' => 'Gullio Films', 'logo' => null])
  ➜  35▕         ->and($r->headers->get('X-Robots-Tag'))->toBe('noindex, nofollow');
     36▕     expect(DB::table('showcases')->where('id', $showcase->id)->value('view_count'))->toBe(1);
  Tests:    2 failed, 1 passed (22 assertions)
```

- Reverted: `git checkout -- api/app/Domain/Slate/Http/Middleware/PublicPageHeaders.php`; `git status --short -- <file>` after: `(clean)`

### BR12 — a member adds a project they do not see to a showcase

- File: `api/app/Domain/Slate/Services/Showcases.php`
- Command (in `api/`): `PRODMEE_ENVIRONMENT_FILE=tests/environment.empty php vendor/bin/pest tests/Feature/Sales/ShowcasesApiTest.php --filter='DA-T14: adding'`
- Exit code with the mutation: 1 (FAILED, as expected)

```
   FAIL  Tests\Feature\Sales\ShowcasesApiTest
  ⨯ DA-T14: adding a project the person does not see, or of another company, is 403; nothing changes             0.67s
   FAILED  Tests\Feature\Sales\ShowcasesApiTest > DA-T14: adding a project the person does not see, or of another co…
  Expected response status code [403] but received 404.
Failed asserting that 404 is identical to 403.
  Tests:    1 failed (1 assertions)
```

- Reverted: `git checkout -- api/app/Domain/Slate/Services/Showcases.php`; `git status --short -- <file>` after: `(clean)`

### BR13 — C1: a new share link shares documents by default

- File: `api/app/Domain/Slate/Http/Controllers/ProjectShareLinkController.php`
- Command (in `api/`): `PRODMEE_ENVIRONMENT_FILE=tests/environment.empty php vendor/bin/pest tests/Feature/Sales/ShareLinksApiTest.php --filter='C1'`
- Exit code with the mutation: 1 (FAILED, as expected)

```
   FAIL  Tests\Feature\Sales\ShareLinksApiTest
  ⨯ C1: a new link shares no documents unless asked; creating again returns the live link (DA-T3)                0.72s
   FAILED  Tests\Feature\Sales\ShareLinksApiTest > C1: a new link shares no documents unless asked; creating again r…
  Failed asserting that true is false.
  ➜  81▕     expect($first->json('data.shareDocuments'))->toBeFalse()
     82▕         ->and($first->json('data.expiresAt'))->toBeNull()
     83▕         ->and($first->json('data.viewCount'))->toBe(0)
     85▕     expect(array_keys((array) $first->json('data')))->toBe(['url', 'shareDocuments', 'expiresAt', 'viewCount', 'lastViewedAt', 'createdAt']);
  Tests:    1 failed (2 assertions)
```

- Reverted: `git checkout -- api/app/Domain/Slate/Http/Controllers/ProjectShareLinkController.php`; `git status --short -- <file>` after: `(clean)`

### BR14 — C2: a deleted showcase still answers (the lookup includes trashed rows)

- File: `api/app/Domain/Slate/Services/PublicPages.php`
- Command (in `api/`): `PRODMEE_ENVIRONMENT_FILE=tests/environment.empty php vendor/bin/pest tests/Feature/Sales/PublicLookupTest.php tests/Feature/Sales/ShowcasesApiTest.php --filter='C2'`
- Exit code with the mutation: 1 (FAILED, as expected)

```
   FAIL  Tests\Feature\Sales\PublicLookupTest
  ⨯ C2: a deleted showcase stops at once; a legacy-shaped token is accepted by the validator                     0.61s
   FAIL  Tests\Feature\Sales\ShowcasesApiTest
  ⨯ C2: changing the projects removes only the dropped row and reorders; delete is soft and the token stops      0.09s
   FAILED  Tests\Feature\Sales\PublicLookupTest > C2: a deleted showcase stops at once; a legacy-shaped token is acc…
  Failed asserting that App\Domain\Slate\Models\Showcase Object #5605 (
     50▕     expect($pages->showcase($token)?->id)->toBe($showcase->id);
  ➜  52▕     expect($pages->showcase($token))->toBeNull()
     53▕         ->and(ShareTokens::valid(ShareTokens::SHARE, 'shr_'.str_repeat('A', 24)))->toBeTrue()
     54▕         ->and(ShareTokens::valid(ShareTokens::SHOWCASE, 'sc_'.str_repeat('a', 24)))->toBeTrue()
     55▕         ->and(ShareTokens::valid(ShareTokens::SHARE, 'sc_'.str_repeat('a', 24)))->toBeFalse()
     56▕         ->and(ShareTokens::valid(ShareTokens::SHARE, 'shr_short'))->toBeFalse();
   FAILED  Tests\Feature\Sales\ShowcasesApiTest > C2: changing the projects removes only the dropped row and reorder…
  Expected response status code [404] but received 200.
Failed asserting that 200 is identical to 404.
    126▕     expect($row?->deleted_at)->not->toBeNull()->and($row?->deleted_by)->toBe($s['owner']->id)
    127▕         ->and(DB::table('showcases')->whereNull('deleted_at')->pluck('id')->all())->toBe([$untouched->id]);
  Tests:    2 failed (11 assertions)
```

- Reverted: `git checkout -- api/app/Domain/Slate/Services/PublicPages.php`; `git status --short -- <file>` after: `(clean)`

### BR15 — DA-T14: a member sees every showcase

- File: `api/app/Domain/Slate/Services/Showcases.php`
- Command (in `api/`): `PRODMEE_ENVIRONMENT_FILE=tests/environment.empty php vendor/bin/pest tests/Feature/Sales/ShowcasesApiTest.php --filter='DA-T14: a member sees'`
- Exit code with the mutation: 1 (FAILED, as expected)

```
   FAIL  Tests\Feature\Sales\ShowcasesApiTest
  ⨯ DA-T14: a member sees only showcases whose projects they all see; others are not listed and 404              0.69s
   FAILED  Tests\Feature\Sales\ShowcasesApiTest > DA-T14: a member sees only showcases whose projects they all see;…
  Failed asserting that two arrays are identical.
  ➜  62▕         ->and(showcaseTitles($mh))->toBe(['Hers']);
  Tests:    1 failed (4 assertions)
```

- Reverted: `git checkout -- api/app/Domain/Slate/Services/Showcases.php`; `git status --short -- <file>` after: `(clean)`

### BR16 — C3: public requests send a person token

- File: `web/src/api/publicFetch.ts`
- Command (in `web/`): `bash -lc "source ~/.nvm/nvm.sh >/dev/null && nvm use >/dev/null && npx vitest run src/public/publicShare.spec.ts -t 'C3'"`
- Exit code with the mutation: 1 (FAILED, as expected)

```
 ❯ src/public/publicShare.spec.ts (9 tests | 1 failed | 7 skipped) 21ms
     × carry no Authorization and no X-Company in a signed-in browser 4ms
 Test Files  1 failed (1)
      Tests  1 failed | 1 passed | 7 skipped (9)
⎯⎯⎯⎯⎯⎯⎯ Failed Tests 1 ⎯⎯⎯⎯⎯⎯⎯
 FAIL  src/public/publicShare.spec.ts > C3: public requests > carry no Authorization and no X-Company in a signed-in browser
AssertionError: expected true to be false // Object.is equality
- Expected
+ Received
     80|       expect(headers.has('Authorization')).toBe(false)
     81|       expect(headers.has('X-Company')).toBe(false)
     82|       expect(init.credentials).toBe('omit')
```

- Reverted: `git checkout -- web/src/api/publicFetch.ts`; `git status --short -- <file>` after: `(clean)`

### BR17 — C3: the guard loads the company store on public pages

- File: `web/src/router/index.ts`
- Command (in `web/`): `bash -lc "source ~/.nvm/nvm.sh >/dev/null && nvm use >/dev/null && npx vitest run src/router/router.spec.ts -t 'public share pages'"`
- Exit code with the mutation: 1 (FAILED, as expected)

```
 ❯ src/router/router.spec.ts (11 tests | 1 failed | 9 skipped) 407ms
     × open signed in without loading the company store 8ms
 Test Files  1 failed (1)
      Tests  1 failed | 1 passed | 9 skipped (11)
TypeError: Cannot read properties of undefined (reading 'status')
⎯⎯⎯⎯⎯⎯⎯ Failed Tests 1 ⎯⎯⎯⎯⎯⎯⎯
 FAIL  src/router/router.spec.ts > public share pages > open signed in without loading the company store
TypeError: Cannot read properties of undefined (reading 'status')
```

- Reverted: `git checkout -- web/src/router/index.ts`; `git status --short -- <file>` after: `(clean)`

### BR18 — QA8: the view on a shown share page is not counted

- File: `api/app/Domain/Slate/Services/PublicPages.php`
- Command (in `api/`): `PRODMEE_ENVIRONMENT_FILE=tests/environment.empty php vendor/bin/pest tests/Feature/Sales/PublicPagesTest.php --filter='S8:'`
- Exit code with the mutation: 1 (FAILED, as expected)

```
   FAIL  Tests\Feature\Sales\PublicPagesTest
  ⨯ S8: the page is read with no person and every write refused; the view is counted after it                    0.71s
   FAILED  Tests\Feature\Sales\PublicPagesTest > S8: the page is read with no person and every write refused; the vi…
  Failed asserting that 0 is identical to 2.
  ➜ 119▕     expect($row?->view_count)->toBe(2)->and($row?->last_viewed_at)->not->toBeNull();
    123▕     expect(DB::table('project_share_links')->where('id', $link->id)->value('view_count'))->toBe(2);
  Tests:    1 failed (4 assertions)
```

- Reverted: `git checkout -- api/app/Domain/Slate/Services/PublicPages.php`; `git status --short -- <file>` after: `(clean)`
