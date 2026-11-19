# P2-04 break-reverts

Status: run 2026-11-18 by Claude Code at `79bbe6f` (clean tree); walk fixes BW1–BW10 at `d35a5be`; re-walk fixes BX1–BX8 at `85341db` (2026-11-19) · Branch `chunk/p2-04-sales-share`, not pushed.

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

## Walk fixes (BW1–BW10, at `d35a5be`)

The same script and method as above (`br-p204-walk.py`): apply one mutation, run the named tests, log verbatim, revert, check the file is clean.

### BW1 — F7: the check stops looking for used keys

- File: `web/scripts/i18n-check.ts`
- Command (in `web/`): `bash -lc "source ~/.nvm/nvm.sh >/dev/null && nvm use >/dev/null && npx vitest run scripts/i18n-check.spec.ts -t 'ui.save'"`
- Exit code with the mutation: 1 (FAILED, as expected)

```
 ❯ scripts/i18n-check.spec.ts (7 tests | 1 failed | 6 skipped) 4ms
     × fails when the code names a key the locales do not have (the old ui.save case) 4ms
 Test Files  1 failed (1)
      Tests  1 failed | 6 skipped (7)
⎯⎯⎯⎯⎯⎯⎯ Failed Tests 1 ⎯⎯⎯⎯⎯⎯⎯
 FAIL  scripts/i18n-check.spec.ts > i18n-check > fails when the code names a key the locales do not have (the old ui.save case)
AssertionError: expected [] to deeply equal [ …(4) ]
- Expected
+ Received
```

- Reverted: `git checkout -- web/scripts/i18n-check.ts`; `git status --short -- <file>` after: `(clean)`

### BW2 — F1: the board is hidden while there is no pitch

- File: `web/src/doors/slate/SalesPage.vue`
- Command (in `web/`): `bash -lc "source ~/.nvm/nvm.sh >/dev/null && nvm use >/dev/null && npx vitest run src/doors/slate/sales.spec.ts -t 'F1'"`
- Exit code with the mutation: 1 (FAILED, as expected)

```
 ❯ src/doors/slate/sales.spec.ts (7 tests | 1 failed | 6 skipped) 64ms
     × F1: with no pitch the six columns still show, under a hint with New pitch (F4) 64ms
 Test Files  1 failed (1)
      Tests  1 failed | 6 skipped (7)
⎯⎯⎯⎯⎯⎯⎯ Failed Tests 1 ⎯⎯⎯⎯⎯⎯⎯
 FAIL  src/doors/slate/sales.spec.ts > SalesPage > F1: with no pitch the six columns still show, under a hint with New pitch (F4)
AssertionError: expected [] to have a length of 6 but got +0
- Expected
+ Received
```

- Reverted: `git checkout -- web/src/doors/slate/SalesPage.vue`; `git status --short -- <file>` after: `(clean)`

### BW3 — F3: Clear leaves the project filter set

- File: `web/src/doors/slate/SalesPage.vue`
- Command (in `web/`): `bash -lc "source ~/.nvm/nvm.sh >/dev/null && nvm use >/dev/null && npx vitest run src/doors/slate/sales.spec.ts -t 'F3, F6'"`
- Exit code with the mutation: 1 (FAILED, as expected)

```
 ❯ src/doors/slate/sales.spec.ts (7 tests | 1 failed | 6 skipped) 124ms
     × F3, F6: the filters are searchable, side by side, with Clear and "N shown" 124ms
 Test Files  1 failed (1)
      Tests  1 failed | 6 skipped (7)
⎯⎯⎯⎯⎯⎯⎯ Failed Tests 1 ⎯⎯⎯⎯⎯⎯⎯
 FAIL  src/doors/slate/sales.spec.ts > SalesPage > F3, F6: the filters are searchable, side by side, with Clear and "N shown"
AssertionError: expected [ DOMWrapper{ …(3) } ] to have a length of 2 but got 1
- Expected
+ Received
    183|     expect((input.element as HTMLInputElement).value).toBe('All projec…
```

- Reverted: `git checkout -- web/src/doors/slate/SalesPage.vue`; `git status --short -- <file>` after: `(clean)`

### BW4 — F5: the header count always counts pitches

- File: `web/src/doors/slate/SalesPage.vue`
- Command (in `web/`): `bash -lc "source ~/.nvm/nvm.sh >/dev/null && nvm use >/dev/null && npx vitest run src/doors/slate/sales.spec.ts -t 'F4, F5'"`
- Exit code with the mutation: 1 (FAILED, as expected)

```
 ❯ src/doors/slate/sales.spec.ts (7 tests | 1 failed | 6 skipped) 71ms
     × F4, F5: the header button and count follow the tab, in the same place 70ms
 Test Files  1 failed (1)
      Tests  1 failed | 6 skipped (7)
⎯⎯⎯⎯⎯⎯⎯ Failed Tests 1 ⎯⎯⎯⎯⎯⎯⎯
 FAIL  src/doors/slate/sales.spec.ts > SalesPage > F4, F5: the header button and count follow the tab, in the same place
AssertionError: expected 'Sales1 pitchNew buyer' to contain '1 buyer'
Expected: "1 buyer"
Received: "Sales1 pitchNew buyer"
    198|     expect(header().find('[data-test="new-buyer"]').exists()).toBe(tru…
    199|     expect(header().find('[data-test="new-pitch"]').exists()).toBe(fal…
```

- Reverted: `git checkout -- web/src/doors/slate/SalesPage.vue`; `git status --short -- <file>` after: `(clean)`

### BW5 — F6: several values kept in the list order, not the order chosen

- File: `web/src/shared/design-system/PmCombobox.vue`
- Command (in `web/`): `bash -lc "source ~/.nvm/nvm.sh >/dev/null && nvm use >/dev/null && npx vitest run src/doors/slate/showcases.spec.ts -t 'C1'"`
- Exit code with the mutation: 1 (FAILED, as expected)

```
 ❯ src/doors/slate/showcases.spec.ts (4 tests | 1 failed | 3 skipped) 70ms
     × C1: a new showcase is sent with documents off, the projects in the order ticked 70ms
 Test Files  1 failed (1)
      Tests  1 failed | 3 skipped (4)
⎯⎯⎯⎯⎯⎯⎯ Failed Tests 1 ⎯⎯⎯⎯⎯⎯⎯
 FAIL  src/doors/slate/showcases.spec.ts > ShowcasesPanel > C1: a new showcase is sent with documents off, the projects in the order ticked
AssertionError: expected [ '1Costa Norte', '2Faro' ] to deeply equal [ '1Faro', '2Costa Norte' ]
- Expected
+ Received
```

- Reverted: `git checkout -- web/src/shared/design-system/PmCombobox.vue`; `git status --short -- <file>` after: `(clean)`

### BW6 — F6: Escape in the picker also reaches the dialog (closing it)

- File: `web/src/shared/design-system/PmCombobox.vue`
- Command (in `web/`): `bash -lc "source ~/.nvm/nvm.sh >/dev/null && nvm use >/dev/null && npx vitest run src/shared/design-system/PmCombobox.spec.ts -t 'Escape'"`
- Exit code with the mutation: 1 (FAILED, as expected)

```
 ❯ src/shared/design-system/PmCombobox.spec.ts (4 tests | 1 failed | 3 skipped) 23ms
     × one value: Escape closes the list and keeps the value; a click chooses; no match says so 22ms
 Test Files  1 failed (1)
      Tests  1 failed | 3 skipped (4)
⎯⎯⎯⎯⎯⎯⎯ Failed Tests 1 ⎯⎯⎯⎯⎯⎯⎯
 FAIL  src/shared/design-system/PmCombobox.spec.ts > PmCombobox > one value: Escape closes the list and keeps the value; a click chooses; no match says so
AssertionError: expected true to be false // Object.is equality
- Expected
+ Received
     98|     expect(reachedWindow).toBe(false)
     99|     expect(value.value).toBe('p1')
    100|     expect((input.element as HTMLInputElement).value).toBe('Costa Nort…
```

- Reverted: `git checkout -- web/src/shared/design-system/PmCombobox.vue`; `git status --short -- <file>` after: `(clean)`

### BW7 — F2: the Sales route does not fill the viewport

- File: `web/src/router/index.ts`
- Command (in `web/`): `bash -lc "source ~/.nvm/nvm.sh >/dev/null && nvm use >/dev/null && npm run e2e -- e2e/sales-share.spec.ts --project=desktop -g 'fills the viewport'"`
- Exit code with the mutation: 1 (FAILED, as expected)

```
  ✓  1 [seed] › e2e/seed.setup.ts:6:1 › the e2e API reads no .env file: only the empty environment file and the variables set (198ms)
  ✓  2 [seed] › e2e/seed.setup.ts:13:1 › seed a fresh database with one owner per project and two companies each (5.0s)
  ✓  3 [setup] › e2e/auth.setup.ts:8:3 › sign in by code (desktop owner) (1.5s)
  ✓  4 [setup] › e2e/auth.setup.ts:8:3 › sign in by code (phone owner) (929ms)
  ✘  5 [desktop] › e2e/sales-share.spec.ts:314:1 › the sales board fills the viewport as the project Board does; the three tabs, empty and with data (walk F1–F5) (3.0s)
    Error: 1920: board bottom
    expect(received).toBeLessThan(expected)
    Expected: < 2
    Received:   2850
    > 409 |     expect(Math.abs(board.y + board.height - height), `${what}: board bottom`).toBeLessThan(2)
    test-results/runs/2026-11-18T22-17-17-351Z/artifacts/sales-share-the-sales-boar-dbd7d-y-and-with-data-walk-F1–F5--desktop/test-failed-1.png
  1 failed
  4 passed (17.9s)
```

- Reverted: `git checkout -- web/src/router/index.ts`; `git status --short -- <file>` after: `(clean)`

### BW8 — F2: the filled tabs lay out their hidden panels too (sharing the height)

- File: `web/src/shared/design-system/PmTabs.vue`
- Command (in `web/`): `bash -lc "source ~/.nvm/nvm.sh >/dev/null && nvm use >/dev/null && npm run e2e -- e2e/sales-share.spec.ts --project=desktop -g 'fills the viewport'"`
- Exit code with the mutation: 1 (FAILED, as expected)

```
  ✓  1 [seed] › e2e/seed.setup.ts:6:1 › the e2e API reads no .env file: only the empty environment file and the variables set (174ms)
  ✓  2 [seed] › e2e/seed.setup.ts:13:1 › seed a fresh database with one owner per project and two companies each (4.7s)
  ✓  3 [setup] › e2e/auth.setup.ts:8:3 › sign in by code (desktop owner) (1.0s)
  ✓  4 [setup] › e2e/auth.setup.ts:8:3 › sign in by code (phone owner) (908ms)
  ✘  5 [desktop] › e2e/sales-share.spec.ts:314:1 › the sales board fills the viewport as the project Board does; the three tabs, empty and with data (walk F1–F5) (2.9s)
    Error: 1920: board bottom
    expect(received).toBeLessThan(expected)
    Expected: < 2
    Received:   638.671875
    > 409 |     expect(Math.abs(board.y + board.height - height), `${what}: board bottom`).toBeLessThan(2)
    test-results/runs/2026-11-18T22-17-36-343Z/artifacts/sales-share-the-sales-boar-dbd7d-y-and-with-data-walk-F1–F5--desktop/test-failed-1.png
  1 failed
  4 passed (17.0s)
```

- Reverted: `git checkout -- web/src/shared/design-system/PmTabs.vue`; `git status --short -- <file>` after: `(clean)`

### BW9 — F2: the cards' hidden hints escape the column (the page grows)

- File: `web/src/doors/slate/SalesBoard.vue`
- Command (in `web/`): `bash -lc "source ~/.nvm/nvm.sh >/dev/null && nvm use >/dev/null && npm run e2e -- e2e/sales-share.spec.ts --project=desktop -g 'fills the viewport'"`
- Exit code with the mutation: 1 (FAILED, as expected)

```
  ✓  1 [seed] › e2e/seed.setup.ts:6:1 › the e2e API reads no .env file: only the empty environment file and the variables set (174ms)
  ✓  2 [seed] › e2e/seed.setup.ts:13:1 › seed a fresh database with one owner per project and two companies each (4.7s)
  ✓  3 [setup] › e2e/auth.setup.ts:8:3 › sign in by code (desktop owner) (742ms)
  ✓  4 [setup] › e2e/auth.setup.ts:8:3 › sign in by code (phone owner) (911ms)
  ✘  5 [desktop] › e2e/sales-share.spec.ts:314:1 › the sales board fills the viewport as the project Board does; the three tabs, empty and with data (walk F1–F5) (3.0s)
    Error: 1920: the page does not scroll
    expect(received).toBe(expected) // Object.is equality
    Expected: false
    Received: true
    > 413 |     ).toBe(false)
      414 |     expect(await noHorizontalScroll(page), `${what}: no page sideways scroll`).toBe(true)
      416 |     for (const status of ['preparing', 'passed']) {
    test-results/runs/2026-11-18T22-17-54-161Z/artifacts/sales-share-the-sales-boar-dbd7d-y-and-with-data-walk-F1–F5--desktop/test-failed-1.png
  1 failed
  4 passed (16.7s)
```

- Reverted: `git checkout -- web/src/doors/slate/SalesBoard.vue`; `git status --short -- <file>` after: `(clean)`

### BW10 — F3: a filter as narrow as its text cuts it (the first width, before the phone fix)

- File: `web/src/shared/design-system/PmCombobox.vue`
- Command (in `web/`): `bash -lc "source ~/.nvm/nvm.sh >/dev/null && nvm use >/dev/null && npm run e2e -- e2e/sales-share.spec.ts"`
- Exit code with the mutation: 1 (FAILED, as expected)

```
  ✓   1 [seed] › e2e/seed.setup.ts:6:1 › the e2e API reads no .env file: only the empty environment file and the variables set (173ms)
  ✓   2 [seed] › e2e/seed.setup.ts:13:1 › seed a fresh database with one owner per project and two companies each (5.6s)
  ✓   3 [setup] › e2e/auth.setup.ts:8:3 › sign in by code (desktop owner) (1.0s)
  ✓   4 [setup] › e2e/auth.setup.ts:8:3 › sign in by code (phone owner) (680ms)
  ✓   5 [desktop] › e2e/sales-share.spec.ts:64:1 › sales: a buyer and pitches, moved and filtered; a member sees only the pitches of their projects (15.0s)
  ✓   6 [desktop] › e2e/sales-share.spec.ts:158:1 › share: the client sees the one-pager signed out and signed in, documents only when shared; a new link stops the old; a showcase (16.4s)
  ✓   7 [desktop] › e2e/sales-share.spec.ts:314:1 › the sales board fills the viewport as the project Board does; the three tabs, empty and with data (walk F1–F5) (4.9s)
  ✘   8 [phone] › e2e/sales-share.spec.ts:64:1 › sales: a buyer and pitches, moved and filtered; a member sees only the pitches of their projects (13.9s)
  ✓   9 [phone] › e2e/sales-share.spec.ts:158:1 › share: the client sees the one-pager signed out and signed in, documents only when shared; a new link stops the old; a showcase (21.6s)
    Error: sales-filter-project text not cut
    expect(received).toBe(expected) // Object.is equality
    Expected: false
    Received: true
    > 135 |     expect(cut, `${id} text not cut`).toBe(false)
    test-results/runs/2026-11-18T22-18-11-669Z/artifacts/sales-share-sales-a-buyer--3780f-e-pitches-of-their-projects-phone/test-failed-1.png
    test-results/runs/2026-11-18T22-18-11-669Z/artifacts/sales-share-sales-a-buyer--3780f-e-pitches-of-their-projects-phone/test-failed-2.png
  1 failed
  8 passed (1.5m)
```

- Reverted: `git checkout -- web/src/shared/design-system/PmCombobox.vue`; `git status --short -- <file>` after: `(clean)`

## Re-walk fixes (BX1–BX8, at `85341db`)

Same pattern: one mutation, the named tests, the exit code and result lines verbatim, then `git checkout` and a clean `git status` for the file. **All 8 failed as expected; each reverted clean.**

### BX1 — G1: the "No pitches yet" hint gets its own New pitch button back

- File: `web/src/doors/slate/SalesPage.vue`
- Command (in `web/`): `source ~/.nvm/nvm.sh && nvm use && npx vitest run src/doors/slate/sales.spec.ts -t 'F1, G1'`
- Exit code with the mutation: 1 (FAILED, as expected)

```
 ❯ src/doors/slate/sales.spec.ts (7 tests | 1 failed | 6 skipped) 55ms
     × F1, G1: with no pitch the six columns still show, under a hint with no button of its own 54ms
 Test Files  1 failed (1)
      Tests  1 failed | 6 skipped (7)
⎯⎯⎯⎯⎯⎯⎯ Failed Tests 1 ⎯⎯⎯⎯⎯⎯⎯
 FAIL  src/doors/slate/sales.spec.ts > SalesPage > F1, G1: with no pitch the six columns still show, under a hint with no button of its own
AssertionError: expected true to be false // Object.is equality
- Expected
+ Received
    151|     expect(hint.text()).toContain('No pitches yet')
    153|     expect(hint.find('button').exists()).toBe(false)
```

- Reverted: `git checkout -- web/src/doors/slate/SalesPage.vue`; `git status --short -- <file>` after: `(clean)`

### BX2 — G1: the add button is not pushed to the right of the tab row

- File: `web/src/shared/design-system/PmTabs.vue`
- Command (in `web/`): `source ~/.nvm/nvm.sh && nvm use && npm run e2e -- e2e/sales-share.spec.ts --project=desktop -g 'fills the viewport'`
- Exit code with the mutation: 1 (FAILED, as expected)

```
  ✘  5 [desktop] › e2e/sales-share.spec.ts:391:1 › the sales board fills the viewport as the project Board does; the three tabs, empty and with data (walk F1–F5) (535ms)
    Error: 1280 empty Pipeline: at the right
    expect(received).toBeLessThan(expected)
    Expected: < 2
    Received:   602.578125
    > 367 |       ).toBeLessThan(2)
      370 |       expect(button.y, `${what}: under the tabs`).toBeGreaterThanOrEqual(list.y + list.height - 1)
    test-results/runs/2026-11-19T00-17-00-471Z/artifacts/sales-share-the-sales-boar-dbd7d-y-and-with-data-walk-F1–F5--desktop/test-failed-1.png
  1 failed
  4 passed (16.4s)
e2e: exit 1; full output, results and failure traces in web/test-results/runs/2026-11-19T00-17-00-471Z
```

- Reverted: `git checkout -- web/src/shared/design-system/PmTabs.vue`; `git status --short -- <file>` after: `(clean)`

### BX3 — STOP: Create can be pressed before the format list has arrived (unit)

- File: `web/src/doors/slate/NewProjectDialog.vue`
- Command (in `web/`): `source ~/.nvm/nvm.sh && nvm use && npx vitest run src/doors/slate/new-project.spec.ts`
- Exit code with the mutation: 1 (FAILED, as expected)

```
 ❯ src/doors/slate/new-project.spec.ts (1 test | 1 failed) 51ms
     × is busy, and Create cannot be pressed, until the format list has arrived 51ms
 Test Files  1 failed (1)
      Tests  1 failed (1)
⎯⎯⎯⎯⎯⎯⎯ Failed Tests 1 ⎯⎯⎯⎯⎯⎯⎯
 FAIL  src/doors/slate/new-project.spec.ts > NewProjectDialog > is busy, and Create cannot be pressed, until the format list has arrived
AssertionError: expected false to be true // Object.is equality
- Expected
+ Received
     64|     expect(format().options).toHaveLength(0)
     65|     expect(dialog().getAttribute('aria-busy')).toBe('true')
     66|     expect(create().disabled).toBe(true)
     67|     expect(create().getAttribute('aria-busy')).toBe('true')
```

- Reverted: `git checkout -- web/src/doors/slate/NewProjectDialog.vue`; `git status --short -- <file>` after: `(clean)`

### BX4 — STOP: the same mutation, the slowed e2e

- File: `web/src/doors/slate/NewProjectDialog.vue`
- Command (in `web/`): `source ~/.nvm/nvm.sh && nvm use && npm run e2e -- e2e/slate.spec.ts -g 'Create pressed before'`
- Exit code with the mutation: 1 (FAILED, as expected)

```
  ✘  5 [desktop] › e2e/slate.spec.ts:503:1 › New project: Create pressed before the format list arrives waits for it, then creates (P2-04 re-walk STOP) (10.6s)
  ✘  6 [phone] › e2e/slate.spec.ts:503:1 › New project: Create pressed before the format list arrives waits for it, then creates (P2-04 re-walk STOP) (10.6s)
    Error: expect(locator).toBeDisabled() failed
    Expected: disabled
    Received: enabled
      - Expect "toBeDisabled" getByTestId('new-create') with timeout 10000ms
        24 × locator resolved to <button type="submit" data-v-d2ff2701="" data-v-67d291c4="" data-test="new-create" class="pm-button pm-button--primary pm-button--md">…</button>
      530 |   await expect(dialog).toHaveAttribute('aria-busy', 'true')
    > 531 |   await expect(page.getByTestId('new-create')).toBeDisabled()
      534 |   await expect(page).toHaveURL(/\/projects\/[0-9a-f-]{36}$/)
    test-results/runs/2026-11-19T00-17-18-986Z/artifacts/slate-New-project-Create-p-34a71-creates-P2-04-re-walk-STOP--desktop/test-failed-1.png
    Error: expect(locator).toBeDisabled() failed
    Expected: disabled
    Received: enabled
      - Expect "toBeDisabled" getByTestId('new-create') with timeout 10000ms
        24 × locator resolved to <button type="submit" data-v-d2ff2701="" data-v-67d291c4="" data-test="new-create" class="pm-button pm-button--primary pm-button--md">…</button>
      530 |   await expect(dialog).toHaveAttribute('aria-busy', 'true')
    > 531 |   await expect(page.getByTestId('new-create')).toBeDisabled()
      534 |   await expect(page).toHaveURL(/\/projects\/[0-9a-f-]{36}$/)
    test-results/runs/2026-11-19T00-17-18-986Z/artifacts/slate-New-project-Create-p-34a71-creates-P2-04-re-walk-STOP--phone/test-failed-1.png
  2 failed
  4 passed (35.2s)
```

- Reverted: `git checkout -- web/src/doors/slate/NewProjectDialog.vue`; `git status --short -- <file>` after: `(clean)`

### BX5 — R1: the project id back in the public project answer

- File: `api/app/Domain/Slate/Http/Resources/PublicProjectResource.php`
- Command (in `api/`): `PRODMEE_ENVIRONMENT_FILE=tests/environment.empty php vendor/bin/pest tests/Feature/Sales/PublicPagesTest.php --filter='D-A1'`
- Exit code with the mutation: 1 (FAILED, as expected)

```
   FAIL  Tests\Feature\Sales\PublicPagesTest
  ⨯ D-A1, DA-T10: the page has exactly the allowlisted keys; no stage,…  0.70s  
   FAILED  Tests\Feature\Sales\PublicPagesTest > D-A1, DA-T10: the page has…    
  Failed asserting that two arrays are identical.
  ➜  38▕     expect(array_keys((array) $r->json('data')))->toBe(PUBLIC_PROJECT_KEYS)
     39▕         ->and($r->json('data.title'))->toBe('Costa Norte')
     40▕         ->and($r->json('data.format'))->toBe(['code' => 'series', 'name' => null])
     41▕         ->and($r->json('data.company'))->toBe(['name' => 'Gullio Films', 'logo' => null])
     42▕         ->and($r->json('data.documents'))->toBe([]);
  Tests:    1 failed (2 assertions)
```

- Reverted: `git checkout -- api/app/Domain/Slate/Http/Resources/PublicProjectResource.php`; `git status --short -- <file>` after: `(clean)`

### BX6 — R2: a view counted even when the share page is unavailable

- File: `api/app/Domain/Slate/Services/PublicPages.php`
- Command (in `api/`): `PRODMEE_ENVIRONMENT_FILE=tests/environment.empty php vendor/bin/pest tests/Feature/Sales/PublicPagesTest.php --filter='R2: unavailable'`
- Exit code with the mutation: 1 (FAILED, as expected)

```
   FAIL  Tests\Feature\Sales\PublicPagesTest
  ⨯ R2: unavailable links (revoked, expired, archived project, suspende… 0.65s  
   FAILED  Tests\Feature\Sales\PublicPagesTest > R2: unavailable links (revo…   
  Failed asserting that two arrays are identical.
  ➜ 208▕         expect($viewed($link->id))->toBe(['view_count' => 0, 'last_viewed_at' => null]);
  Tests:    1 failed (7 assertions)
```

- Reverted: `git checkout -- api/app/Domain/Slate/Services/PublicPages.php`; `git status --short -- <file>` after: `(clean)`

### BX7 — R2: the share page is read (and counted) before the miss limiter is checked

- File: `api/app/Domain/Slate/Http/Controllers/PublicShareController.php`
- Command (in `api/`): `PRODMEE_ENVIRONMENT_FILE=tests/environment.empty php vendor/bin/pest tests/Feature/Sales/PublicPagesTest.php --filter='miss limiter'`
- Exit code with the mutation: 1 (FAILED, as expected)

```
   FAIL  Tests\Feature\Sales\PublicPagesTest
  ⨯ R2: a request refused by the miss limiter (429) counts no view       0.64s  
   FAILED  Tests\Feature\Sales\PublicPagesTest > R2: a request refused by th…   
  Failed asserting that two arrays are identical.
  ➜ 218▕     expect($viewed($link->id))->toBe(['view_count' => 0, 'last_viewed_at' => null]);
  Tests:    1 failed (22 assertions)
```

- Reverted: `git checkout -- api/app/Domain/Slate/Http/Controllers/PublicShareController.php`; `git status --short -- <file>` after: `(clean)`

### BX8 — R3: the public logo becomes one URL instead of {sm, lg}

- File: `api/app/Domain/Tenancy/Services/Companies.php`
- Command (in `api/`): `PRODMEE_ENVIRONMENT_FILE=tests/environment.empty php vendor/bin/pest tests/Feature/Sales --filter='R3'`
- Exit code with the mutation: 1 (FAILED, as expected)

```
   FAIL  Tests\Feature\Sales\PublicPagesTest
  ⨯ R3: the company block is exactly its name and its logo, with a logo… 0.67s  
   FAIL  Tests\Feature\Sales\PublicShowcaseTest
  ⨯ R3: the showcase's company block is exactly its name and its logo,…  0.03s  
   FAILED  Tests\Feature\Sales\PublicPagesTest > R3: the company block is ex…   
  Failed asserting that two arrays are identical.
    177▕     expect(array_keys((array) $r->json('data.company')))->toBe(['name', 'logo'])
  ➜ 178▕         ->and(array_keys((array) $r->json('data.company.logo')))->toBe(['sm', 'lg'])
    179▕         ->and($r->json('data.company'))->toBe([
   FAILED  Tests\Feature\Sales\PublicShowcaseTest > R3: the showcase's compa…   
  Failed asserting that two arrays are identical.
  ➜ 107▕     expect(array_keys((array) $r->json('data.company.logo')))->toBe(['sm', 'lg'])
    108▕         ->and($r->json('data.company'))->toBe([
  Tests:    2 failed (5 assertions)
```

- Reverted: `git checkout -- api/app/Domain/Tenancy/Services/Companies.php`; `git status --short -- <file>` after: `(clean)`
