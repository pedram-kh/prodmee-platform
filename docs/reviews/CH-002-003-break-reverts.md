# CH-002 + CH-003 — break-reverts

Each change undone on its own, its tests run, the change restored (`git status` empty after each). Each log starts with the revert's `git diff` (it names the file it breaks), then the runs, verbatim. The unit runs are shortened by the revert script, and say so here: CH-002's to the last 40 non-blank lines of `authStore.spec.ts` and `router.spec.ts`; CH-003's `showcaseCarousel.spec.ts` to its failure lines and counts. The e2e runs: CH-002's `session.spec.ts` and CH-003's `visitor-showcase.spec.ts` (dev server; the API, web and worker server lines left out). Full e2e output in the `web/test-results/runs/<time>-dev/` folder each run names. Run on `6eb4d65` (CH-002) and `3ebd610` (CH-003).

## CH-002 (A4): the old `loadMe()` restored (any answer but 200 forgets the token)

The revert's diff, then the runs, verbatim (the log as written):

```
diff --git a/web/src/shared/auth/authStore.ts b/web/src/shared/auth/authStore.ts
index df4ceb7..b502bca 100644
--- a/web/src/shared/auth/authStore.ts
+++ b/web/src/shared/auth/authStore.ts
@@ -68,7 +68,12 @@ export const useAuthStore = defineStore('auth', () => {
     return response.data.data.user
   }
 
-  /** Loads the user for a stored token (after a reload). Returns null when signed out. */
+  /**
+   * Loads the user for a stored token (after a reload). Returns null when signed out, or when the
+   * check got no answer. Only a 401 (the API refused the token) forgets the token. Status 0 (the
+   * request was aborted, a page left while it was in flight, or the network dropped) and a 5xx
+   * keep it: the person is still signed in and the next navigation checks again (CH-002, TD-074).
+   */
   async function loadMe(): Promise<UserResource | null> {
     if (!token.value) return null
     if (user.value) return user.value
       × 0 (no answer: aborted (a page left in flight) or the network dropped): null, the token and the company kept; the next check asks again 2ms
       × 503 (the API is down): null, the token and the company kept; the next check asks again 1ms
       × 500 (a server error): null, the token and the company kept; the next check asks again 0ms
 ❯ src/router/router.spec.ts (14 tests | 2 failed) 777ms
     × a check answered 0 keeps the person signed in; the next page checks again 3ms
     × a check answered 503 keeps the person signed in; the next page checks again 1ms
⎯⎯⎯⎯⎯⎯⎯ Failed Tests 5 ⎯⎯⎯⎯⎯⎯⎯
 FAIL  src/router/router.spec.ts > the route guard > a check answered 0 keeps the person signed in; the next page checks again
 FAIL  src/router/router.spec.ts > the route guard > a check answered 503 keeps the person signed in; the next page checks again
AssertionError: expected 'login' to be 'slate-board' // Object.is equality
Expected: "slate-board"
Received: "login"
 ❯ src/router/router.spec.ts:185:46
    183|
    184|       await router.push('/slate')
    185|       expect(router.currentRoute.value.name).toBe('slate-board')
       |                                              ^
    186|       expect(useAuthStore().isSignedIn).toBe(true)
    187|       expect(api.v1MeShow).toHaveBeenCalledTimes(1)
⎯⎯⎯⎯⎯⎯⎯⎯⎯⎯⎯⎯⎯⎯⎯⎯⎯⎯⎯⎯⎯⎯⎯⎯[1/5]⎯
 FAIL  src/shared/auth/authStore.spec.ts > authStore > loadMe: what each answer does to the session > 0 (no answer: aborted (a page left in flight) or the network dropped): null, the token and the company kept; the next check asks again
 FAIL  src/shared/auth/authStore.spec.ts > authStore > loadMe: what each answer does to the session > 503 (the API is down): null, the token and the company kept; the next check asks again
 FAIL  src/shared/auth/authStore.spec.ts > authStore > loadMe: what each answer does to the session > 500 (a server error): null, the token and the company kept; the next check asks again
AssertionError: expected false to be true // Object.is equality
- Expected
+ Received
- true
+ false
 ❯ src/shared/auth/authStore.spec.ts:145:31
    143|
    144|       expect(await auth.loadMe()).toBeNull()
    145|       expect(auth.isSignedIn).toBe(true)
       |                               ^
    146|       expect(getToken()).toBe('uuid|prodmee_t')
    147|       expect(getCompany()).toBe('0192f0c8-0000-7000-8000-00000000000a')
⎯⎯⎯⎯⎯⎯⎯⎯⎯⎯⎯⎯⎯⎯⎯⎯⎯⎯⎯⎯⎯⎯⎯⎯[2/5]⎯
 Test Files  2 failed | 1 passed (3)
      Tests  5 failed | 23 passed (28)
   Start at  01:38:19
   Duration  1.20s (transform 897ms, setup 114ms, import 609ms, tests 829ms, environment 772ms)

> prodmee-web@0.0.0 e2e
> node scripts/e2e-preflight.mjs && node scripts/e2e-run.mjs session.spec.ts


Running 6 tests using 1 worker

  ✓  1 [seed] › e2e/seed.setup.ts:6:1 › the e2e API reads no .env file: only the empty environment file and the variables set (161ms)
  ✓  2 [seed] › e2e/seed.setup.ts:13:1 › seed a fresh database with one owner per project and two companies each (4.6s)
  ✓  3 [setup] › e2e/auth.setup.ts:8:3 › sign in by code (desktop owner) (1.3s)
  ✓  4 [setup] › e2e/auth.setup.ts:8:3 › sign in by code (phone owner) (2.7s)
  ✘  5 [desktop] › e2e/session.spec.ts:15:1 › a sign-in check that does not finish keeps the person signed in (TD-074) (11.0s)
  ✘  6 [phone] › e2e/session.spec.ts:15:1 › a sign-in check that does not finish keeps the person signed in (TD-074) (11.0s)


  1) [desktop] › e2e/session.spec.ts:15:1 › a sign-in check that does not finish keeps the person signed in (TD-074) 

    Error: expect(locator).toBeVisible() failed

    Locator: getByTestId('greeting')
    Expected: visible
    Timeout: 10000ms
    Error: element(s) not found

    Call log:
      - Expect "toBeVisible" getByTestId('greeting') with timeout 10000ms
      - waiting for getByTestId('greeting')


      40 |   await page.goto('/')
      41 |   release()
    > 42 |   await expect(page.getByTestId('greeting')).toBeVisible()
         |                                              ^
      43 |   await expect(page).not.toHaveURL(/\/login/)
      44 |   expect(await storedToken(page), 'left mid-check: the token is kept').toBe(token)
      45 |
        at /Users/pedram/Desktop/PROJECT/Gullio/prodmee-platform/web/e2e/session.spec.ts:42:46

    attachment #1: screenshot (image/png) ──────────────────────────────────────────────────────────
    test-results/runs/2026-11-26T00-38-20-806Z-dev/artifacts/session-a-sign-in-check-th-18146-he-person-signed-in-TD-074--desktop/test-failed-1.png
    ────────────────────────────────────────────────────────────────────────────────────────────────

    Error Context: test-results/runs/2026-11-26T00-38-20-806Z-dev/artifacts/session-a-sign-in-check-th-18146-he-person-signed-in-TD-074--desktop/error-context.md

    attachment #3: trace (application/zip) ─────────────────────────────────────────────────────────
    test-results/runs/2026-11-26T00-38-20-806Z-dev/artifacts/session-a-sign-in-check-th-18146-he-person-signed-in-TD-074--desktop/trace.zip
    Usage:

        npx playwright show-trace test-results/runs/2026-11-26T00-38-20-806Z-dev/artifacts/session-a-sign-in-check-th-18146-he-person-signed-in-TD-074--desktop/trace.zip

    ────────────────────────────────────────────────────────────────────────────────────────────────

  2) [phone] › e2e/session.spec.ts:15:1 › a sign-in check that does not finish keeps the person signed in (TD-074) 

    Error: expect(locator).toBeVisible() failed

    Locator: getByTestId('greeting')
    Expected: visible
    Timeout: 10000ms
    Error: element(s) not found

    Call log:
      - Expect "toBeVisible" getByTestId('greeting') with timeout 10000ms
      - waiting for getByTestId('greeting')


      40 |   await page.goto('/')
      41 |   release()
    > 42 |   await expect(page.getByTestId('greeting')).toBeVisible()
         |                                              ^
      43 |   await expect(page).not.toHaveURL(/\/login/)
      44 |   expect(await storedToken(page), 'left mid-check: the token is kept').toBe(token)
      45 |
        at /Users/pedram/Desktop/PROJECT/Gullio/prodmee-platform/web/e2e/session.spec.ts:42:46

    attachment #1: screenshot (image/png) ──────────────────────────────────────────────────────────
    test-results/runs/2026-11-26T00-38-20-806Z-dev/artifacts/session-a-sign-in-check-th-18146-he-person-signed-in-TD-074--phone/test-failed-1.png
    ────────────────────────────────────────────────────────────────────────────────────────────────

    Error Context: test-results/runs/2026-11-26T00-38-20-806Z-dev/artifacts/session-a-sign-in-check-th-18146-he-person-signed-in-TD-074--phone/error-context.md

    attachment #3: trace (application/zip) ─────────────────────────────────────────────────────────
    test-results/runs/2026-11-26T00-38-20-806Z-dev/artifacts/session-a-sign-in-check-th-18146-he-person-signed-in-TD-074--phone/trace.zip
    Usage:

        npx playwright show-trace test-results/runs/2026-11-26T00-38-20-806Z-dev/artifacts/session-a-sign-in-check-th-18146-he-person-signed-in-TD-074--phone/trace.zip

    ────────────────────────────────────────────────────────────────────────────────────────────────

  2 failed
    [desktop] › e2e/session.spec.ts:15:1 › a sign-in check that does not finish keeps the person signed in (TD-074) 
    [phone] › e2e/session.spec.ts:15:1 › a sign-in check that does not finish keeps the person signed in (TD-074) 
  4 passed (32.7s)

e2e: exit 1; full output, results and failure traces in web/test-results/runs/2026-11-26T00-38-20-806Z-dev
```

## CH-003: the no-wrap rule undone (the centre wraps from the last to the first)

The revert's diff, then the runs, verbatim (the log as written):

```
diff --git a/web/src/public/ShowcaseCarousel.vue b/web/src/public/ShowcaseCarousel.vue
index 3839cf4..2e2cb4f 100644
--- a/web/src/public/ShowcaseCarousel.vue
+++ b/web/src/public/ShowcaseCarousel.vue
@@ -47,7 +47,7 @@ function place(i: number): string {
 
 /** No wrap: it stops at the first and the last project. */
 function go(i: number): void {
-  index.value = Math.min(Math.max(i, 0), last.value)
+  index.value = (i + props.projects.length) % props.projects.length
 }
 
 const root = ref<HTMLElement | null>(null)
     × moves with the arrow keys inside the carousel, without wrapping 8ms
⎯⎯⎯⎯⎯⎯⎯ Failed Tests 1 ⎯⎯⎯⎯⎯⎯⎯
 FAIL  src/public/showcaseCarousel.spec.ts > the client showcase carousel (CH-003) > moves with the arrow keys inside the carousel, without wrapping
AssertionError: expected 4 to be +0 // Object.is equality
 Test Files  1 failed (1)
      Tests  1 failed | 7 passed (8)

> prodmee-web@0.0.0 e2e
> node scripts/e2e-preflight.mjs && node scripts/e2e-run.mjs visitor-showcase.spec.ts


Running 6 tests using 1 worker

  ✓  1 [seed] › e2e/seed.setup.ts:6:1 › the e2e API reads no .env file: only the empty environment file and the variables set (165ms)
  ✓  2 [seed] › e2e/seed.setup.ts:13:1 › seed a fresh database with one owner per project and two companies each (4.7s)
  ✓  3 [setup] › e2e/auth.setup.ts:8:3 › sign in by code (desktop owner) (1.4s)
  ✓  4 [setup] › e2e/auth.setup.ts:8:3 › sign in by code (phone owner) (1.7s)
  ✘  5 [desktop] › e2e/visitor-showcase.spec.ts:74:1 › a client moves through a showcase carousel, opens the centre project, shows all (CH-003) (19.0s)
  ✘  6 [phone] › e2e/visitor-showcase.spec.ts:74:1 › a client moves through a showcase carousel, opens the centre project, shows all (CH-003) (20.3s)


  1) [desktop] › e2e/visitor-showcase.spec.ts:74:1 › a client moves through a showcase carousel, opens the centre project, shows all (CH-003) 

    Error: expect(locator).toHaveAttribute(expected) failed

    Locator:  getByTestId('public-showcase-carousel')
    Expected: "4"
    Received: "0"
    Timeout:  10000ms

    Call log:
      - Expect "toHaveAttribute" getByTestId('public-showcase-carousel') with timeout 10000ms
      - waiting for getByTestId('public-showcase-carousel')
        24 × locator resolved to <section data-index="0" class="carousel" data-v-eea44add="" data-v-8f87826d="" aria-label="Projects" data-test="public-showcase-carousel">…</section>
           - unexpected value "0"


      59 |   es: boolean,
      60 | ) {
    > 61 |   await expect(carousel).toHaveAttribute('data-index', String(index))
         |                          ^
      62 |   await expect(carousel.getByTestId('carousel-status')).toContainText(
      63 |     es ? `${index + 1} de ${of}` : `${index + 1} of ${of}`,
      64 |   )
        at expectCentre (/Users/pedram/Desktop/PROJECT/Gullio/prodmee-platform/web/e2e/visitor-showcase.spec.ts:61:26)
        at /Users/pedram/Desktop/PROJECT/Gullio/prodmee-platform/web/e2e/visitor-showcase.spec.ts:176:9

    attachment #1: screenshot (image/png) ──────────────────────────────────────────────────────────
    test-results/runs/2026-11-26T00-56-06-912Z-dev/artifacts/visitor-showcase-a-client--16e4a-e-project-shows-all-CH-003--desktop/test-failed-1.png
    ────────────────────────────────────────────────────────────────────────────────────────────────

    attachment #2: screenshot (image/png) ──────────────────────────────────────────────────────────
    test-results/runs/2026-11-26T00-56-06-912Z-dev/artifacts/visitor-showcase-a-client--16e4a-e-project-shows-all-CH-003--desktop/test-failed-2.png
    ────────────────────────────────────────────────────────────────────────────────────────────────

    Error Context: test-results/runs/2026-11-26T00-56-06-912Z-dev/artifacts/visitor-showcase-a-client--16e4a-e-project-shows-all-CH-003--desktop/error-context.md

    attachment #4: trace (application/zip) ─────────────────────────────────────────────────────────
    test-results/runs/2026-11-26T00-56-06-912Z-dev/artifacts/visitor-showcase-a-client--16e4a-e-project-shows-all-CH-003--desktop/trace.zip
    Usage:

        npx playwright show-trace test-results/runs/2026-11-26T00-56-06-912Z-dev/artifacts/visitor-showcase-a-client--16e4a-e-project-shows-all-CH-003--desktop/trace.zip

    ────────────────────────────────────────────────────────────────────────────────────────────────

  2) [phone] › e2e/visitor-showcase.spec.ts:74:1 › a client moves through a showcase carousel, opens the centre project, shows all (CH-003) 

    Error: expect(locator).toHaveAttribute(expected) failed

    Locator:  getByTestId('public-showcase-carousel')
    Expected: "4"
    Received: "0"
    Timeout:  10000ms

    Call log:
      - Expect "toHaveAttribute" getByTestId('public-showcase-carousel') with timeout 10000ms
      - waiting for getByTestId('public-showcase-carousel')
        24 × locator resolved to <section data-index="0" class="carousel" data-v-eea44add="" data-v-8f87826d="" aria-label="Proyectos" data-test="public-showcase-carousel">…</section>
           - unexpected value "0"


      59 |   es: boolean,
      60 | ) {
    > 61 |   await expect(carousel).toHaveAttribute('data-index', String(index))
         |                          ^
      62 |   await expect(carousel.getByTestId('carousel-status')).toContainText(
      63 |     es ? `${index + 1} de ${of}` : `${index + 1} of ${of}`,
      64 |   )
        at expectCentre (/Users/pedram/Desktop/PROJECT/Gullio/prodmee-platform/web/e2e/visitor-showcase.spec.ts:61:26)
        at /Users/pedram/Desktop/PROJECT/Gullio/prodmee-platform/web/e2e/visitor-showcase.spec.ts:176:9

    attachment #1: screenshot (image/png) ──────────────────────────────────────────────────────────
    test-results/runs/2026-11-26T00-56-06-912Z-dev/artifacts/visitor-showcase-a-client--16e4a-e-project-shows-all-CH-003--phone/test-failed-1.png
    ────────────────────────────────────────────────────────────────────────────────────────────────

    attachment #2: screenshot (image/png) ──────────────────────────────────────────────────────────
    test-results/runs/2026-11-26T00-56-06-912Z-dev/artifacts/visitor-showcase-a-client--16e4a-e-project-shows-all-CH-003--phone/test-failed-2.png
    ────────────────────────────────────────────────────────────────────────────────────────────────

    Error Context: test-results/runs/2026-11-26T00-56-06-912Z-dev/artifacts/visitor-showcase-a-client--16e4a-e-project-shows-all-CH-003--phone/error-context.md

    attachment #4: trace (application/zip) ─────────────────────────────────────────────────────────
    test-results/runs/2026-11-26T00-56-06-912Z-dev/artifacts/visitor-showcase-a-client--16e4a-e-project-shows-all-CH-003--phone/trace.zip
    Usage:

        npx playwright show-trace test-results/runs/2026-11-26T00-56-06-912Z-dev/artifacts/visitor-showcase-a-client--16e4a-e-project-shows-all-CH-003--phone/trace.zip

    ────────────────────────────────────────────────────────────────────────────────────────────────

  2 failed
    [desktop] › e2e/visitor-showcase.spec.ts:74:1 › a client moves through a showcase carousel, opens the centre project, shows all (CH-003) 
    [phone] › e2e/visitor-showcase.spec.ts:74:1 › a client moves through a showcase carousel, opens the centre project, shows all (CH-003) 
  4 passed (49.9s)

e2e: exit 1; full output, results and failure traces in web/test-results/runs/2026-11-26T00-56-06-912Z-dev
```

## CH-003: the centre-only link undone (a side card opens its project)

The revert's diff, then the runs, verbatim (the log as written):

```
diff --git a/web/src/public/ShowcaseCarousel.vue b/web/src/public/ShowcaseCarousel.vue
index 3839cf4..7d0e587 100644
--- a/web/src/public/ShowcaseCarousel.vue
+++ b/web/src/public/ShowcaseCarousel.vue
@@ -56,11 +56,6 @@ const thumbs = ref<HTMLElement | null>(null)
 
 // A side card's click brings it to the centre; only the centre card opens its page.
 function onCardClick(event: MouseEvent, i: number, navigate: (e?: MouseEvent) => unknown): void {
-  if (i !== index.value) {
-    event.preventDefault()
-    go(i)
-    return
-  }
   void navigate(event)
 }
 
     × a side card's click centres it without opening; the centre card's click opens its page 7ms
⎯⎯⎯⎯⎯⎯⎯ Failed Tests 1 ⎯⎯⎯⎯⎯⎯⎯
 FAIL  src/public/showcaseCarousel.spec.ts > the client showcase carousel (CH-003) > a side card's click centres it without opening; the centre card's click opens its page
AssertionError: expected +0 to be 1 // Object.is equality
 Test Files  1 failed (1)
      Tests  1 failed | 7 passed (8)

> prodmee-web@0.0.0 e2e
> node scripts/e2e-preflight.mjs && node scripts/e2e-run.mjs visitor-showcase.spec.ts


Running 6 tests using 1 worker

  ✓  1 [seed] › e2e/seed.setup.ts:6:1 › the e2e API reads no .env file: only the empty environment file and the variables set (161ms)
  ✓  2 [seed] › e2e/seed.setup.ts:13:1 › seed a fresh database with one owner per project and two companies each (4.7s)
  ✓  3 [setup] › e2e/auth.setup.ts:8:3 › sign in by code (desktop owner) (1.3s)
  ✓  4 [setup] › e2e/auth.setup.ts:8:3 › sign in by code (phone owner) (2.7s)
  ✘  5 [desktop] › e2e/visitor-showcase.spec.ts:74:1 › a client moves through a showcase carousel, opens the centre project, shows all (CH-003) (18.2s)
  ✘  6 [phone] › e2e/visitor-showcase.spec.ts:74:1 › a client moves through a showcase carousel, opens the centre project, shows all (CH-003) (20.5s)


  1) [desktop] › e2e/visitor-showcase.spec.ts:74:1 › a client moves through a showcase carousel, opens the centre project, shows all (CH-003) 

    Error: expect(locator).toHaveAttribute(expected) failed

    Locator: getByTestId('public-showcase-carousel')
    Expected: "3"
    Timeout: 10000ms
    Error: element(s) not found

    Call log:
      - Expect "toHaveAttribute" getByTestId('public-showcase-carousel') with timeout 10000ms
      - waiting for getByTestId('public-showcase-carousel')
        - locator resolved to <section data-index="4" class="carousel" data-v-eea44add="" data-v-8f87826d="" aria-label="Projects" data-test="public-showcase-carousel">…</section>
        - unexpected value "4"


      59 |   es: boolean,
      60 | ) {
    > 61 |   await expect(carousel).toHaveAttribute('data-index', String(index))
         |                          ^
      62 |   await expect(carousel.getByTestId('carousel-status')).toContainText(
      63 |     es ? `${index + 1} de ${of}` : `${index + 1} of ${of}`,
      64 |   )
        at expectCentre (/Users/pedram/Desktop/PROJECT/Gullio/prodmee-platform/web/e2e/visitor-showcase.spec.ts:61:26)
        at /Users/pedram/Desktop/PROJECT/Gullio/prodmee-platform/web/e2e/visitor-showcase.spec.ts:186:9

    attachment #1: screenshot (image/png) ──────────────────────────────────────────────────────────
    test-results/runs/2026-11-26T00-56-58-576Z-dev/artifacts/visitor-showcase-a-client--16e4a-e-project-shows-all-CH-003--desktop/test-failed-1.png
    ────────────────────────────────────────────────────────────────────────────────────────────────

    attachment #2: screenshot (image/png) ──────────────────────────────────────────────────────────
    test-results/runs/2026-11-26T00-56-58-576Z-dev/artifacts/visitor-showcase-a-client--16e4a-e-project-shows-all-CH-003--desktop/test-failed-2.png
    ────────────────────────────────────────────────────────────────────────────────────────────────

    Error Context: test-results/runs/2026-11-26T00-56-58-576Z-dev/artifacts/visitor-showcase-a-client--16e4a-e-project-shows-all-CH-003--desktop/error-context.md

    attachment #4: trace (application/zip) ─────────────────────────────────────────────────────────
    test-results/runs/2026-11-26T00-56-58-576Z-dev/artifacts/visitor-showcase-a-client--16e4a-e-project-shows-all-CH-003--desktop/trace.zip
    Usage:

        npx playwright show-trace test-results/runs/2026-11-26T00-56-58-576Z-dev/artifacts/visitor-showcase-a-client--16e4a-e-project-shows-all-CH-003--desktop/trace.zip

    ────────────────────────────────────────────────────────────────────────────────────────────────

  2) [phone] › e2e/visitor-showcase.spec.ts:74:1 › a client moves through a showcase carousel, opens the centre project, shows all (CH-003) 

    Error: expect(locator).toHaveAttribute(expected) failed

    Locator: getByTestId('public-showcase-carousel')
    Expected: "3"
    Timeout: 10000ms
    Error: element(s) not found

    Call log:
      - Expect "toHaveAttribute" getByTestId('public-showcase-carousel') with timeout 10000ms
      - waiting for getByTestId('public-showcase-carousel')
        - locator resolved to <section data-index="4" class="carousel" data-v-eea44add="" data-v-8f87826d="" aria-label="Proyectos" data-test="public-showcase-carousel">…</section>
        - unexpected value "4"


      59 |   es: boolean,
      60 | ) {
    > 61 |   await expect(carousel).toHaveAttribute('data-index', String(index))
         |                          ^
      62 |   await expect(carousel.getByTestId('carousel-status')).toContainText(
      63 |     es ? `${index + 1} de ${of}` : `${index + 1} of ${of}`,
      64 |   )
        at expectCentre (/Users/pedram/Desktop/PROJECT/Gullio/prodmee-platform/web/e2e/visitor-showcase.spec.ts:61:26)
        at /Users/pedram/Desktop/PROJECT/Gullio/prodmee-platform/web/e2e/visitor-showcase.spec.ts:186:9

    attachment #1: screenshot (image/png) ──────────────────────────────────────────────────────────
    test-results/runs/2026-11-26T00-56-58-576Z-dev/artifacts/visitor-showcase-a-client--16e4a-e-project-shows-all-CH-003--phone/test-failed-2.png
    ────────────────────────────────────────────────────────────────────────────────────────────────

    attachment #2: screenshot (image/png) ──────────────────────────────────────────────────────────
    test-results/runs/2026-11-26T00-56-58-576Z-dev/artifacts/visitor-showcase-a-client--16e4a-e-project-shows-all-CH-003--phone/test-failed-1.png
    ────────────────────────────────────────────────────────────────────────────────────────────────

    Error Context: test-results/runs/2026-11-26T00-56-58-576Z-dev/artifacts/visitor-showcase-a-client--16e4a-e-project-shows-all-CH-003--phone/error-context.md

    attachment #4: trace (application/zip) ─────────────────────────────────────────────────────────
    test-results/runs/2026-11-26T00-56-58-576Z-dev/artifacts/visitor-showcase-a-client--16e4a-e-project-shows-all-CH-003--phone/trace.zip
    Usage:

        npx playwright show-trace test-results/runs/2026-11-26T00-56-58-576Z-dev/artifacts/visitor-showcase-a-client--16e4a-e-project-shows-all-CH-003--phone/trace.zip

    ────────────────────────────────────────────────────────────────────────────────────────────────

  2 failed
    [desktop] › e2e/visitor-showcase.spec.ts:74:1 › a client moves through a showcase carousel, opens the centre project, shows all (CH-003) 
    [phone] › e2e/visitor-showcase.spec.ts:74:1 › a client moves through a showcase carousel, opens the centre project, shows all (CH-003) 
  4 passed (50.3s)

e2e: exit 1; full output, results and failure traces in web/test-results/runs/2026-11-26T00-56-58-576Z-dev
```

## CH-003: Show all undone (the grid never shown)

The revert's diff, then the runs, verbatim (the log as written):

```
diff --git a/web/src/public/PublicShowcasePage.vue b/web/src/public/PublicShowcasePage.vue
index 97509a6..afe2a1a 100644
--- a/web/src/public/PublicShowcasePage.vue
+++ b/web/src/public/PublicShowcasePage.vue
@@ -44,7 +44,7 @@ onMounted(load)
 watch(token, load)
 
 const view = computed<'carousel' | 'all'>(() => (route.query.view === 'all' ? 'all' : 'carousel'))
-const showAll = computed(() => view.value === 'all' && (page.value?.projects.length ?? 0) > 1)
+const showAll = computed(() => false)
 
 function setView(next: 'carousel' | 'all'): void {
   if (next === view.value) return
     × Show all is the grid as before, kept in the address (replaced) and switched back 6ms
     × ?view=all in the address opens Show all 5ms
⎯⎯⎯⎯⎯⎯⎯ Failed Tests 2 ⎯⎯⎯⎯⎯⎯⎯
 FAIL  src/public/showcaseCarousel.spec.ts > the client showcase carousel (CH-003) > Show all is the grid as before, kept in the address (replaced) and switched back
AssertionError: expected true to be false // Object.is equality
 FAIL  src/public/showcaseCarousel.spec.ts > the client showcase carousel (CH-003) > ?view=all in the address opens Show all
AssertionError: expected [] to have a length of 5 but got +0
 Test Files  1 failed (1)
      Tests  2 failed | 6 passed (8)

> prodmee-web@0.0.0 e2e
> node scripts/e2e-preflight.mjs && node scripts/e2e-run.mjs visitor-showcase.spec.ts


Running 6 tests using 1 worker

  ✓  1 [seed] › e2e/seed.setup.ts:6:1 › the e2e API reads no .env file: only the empty environment file and the variables set (160ms)
  ✓  2 [seed] › e2e/seed.setup.ts:13:1 › seed a fresh database with one owner per project and two companies each (4.6s)
  ✓  3 [setup] › e2e/auth.setup.ts:8:3 › sign in by code (desktop owner) (1.3s)
  ✓  4 [setup] › e2e/auth.setup.ts:8:3 › sign in by code (phone owner) (2.8s)
  ✘  5 [desktop] › e2e/visitor-showcase.spec.ts:74:1 › a client moves through a showcase carousel, opens the centre project, shows all (CH-003) (19.6s)
  ✘  6 [phone] › e2e/visitor-showcase.spec.ts:74:1 › a client moves through a showcase carousel, opens the centre project, shows all (CH-003) (20.9s)


  1) [desktop] › e2e/visitor-showcase.spec.ts:74:1 › a client moves through a showcase carousel, opens the centre project, shows all (CH-003) 

    Error: expect(locator).toHaveCount(expected) failed

    Locator:  getByTestId('public-showcase-projects').locator('li')
    Expected: 5
    Received: 0
    Timeout:  10000ms

    Call log:
      - Expect "toHaveCount" getByTestId('public-showcase-projects').locator('li') with timeout 10000ms
      - waiting for getByTestId('public-showcase-projects').locator('li')
        24 × locator resolved to 0 elements
           - unexpected value "0"


      223 |   await expect(client).toHaveURL(new RegExp(`${five}\\?view=all$`))
      224 |   await expect(client.getByTestId('public-view-all')).toHaveAttribute('aria-pressed', 'true')
    > 225 |   await expect(client.getByTestId('public-showcase-projects').locator('li')).toHaveCount(5)
          |                                                                              ^
      226 |   await expect(carousel).toHaveCount(0)
      227 |   expect(await client.evaluate(() => history.length)).toBe(entries)
      228 |   expect(await noHorizontalScroll(client)).toBe(true)
        at /Users/pedram/Desktop/PROJECT/Gullio/prodmee-platform/web/e2e/visitor-showcase.spec.ts:225:78

    attachment #1: screenshot (image/png) ──────────────────────────────────────────────────────────
    test-results/runs/2026-11-26T00-57-50-588Z-dev/artifacts/visitor-showcase-a-client--16e4a-e-project-shows-all-CH-003--desktop/test-failed-1.png
    ────────────────────────────────────────────────────────────────────────────────────────────────

    attachment #2: screenshot (image/png) ──────────────────────────────────────────────────────────
    test-results/runs/2026-11-26T00-57-50-588Z-dev/artifacts/visitor-showcase-a-client--16e4a-e-project-shows-all-CH-003--desktop/test-failed-2.png
    ────────────────────────────────────────────────────────────────────────────────────────────────

    Error Context: test-results/runs/2026-11-26T00-57-50-588Z-dev/artifacts/visitor-showcase-a-client--16e4a-e-project-shows-all-CH-003--desktop/error-context.md

    attachment #4: trace (application/zip) ─────────────────────────────────────────────────────────
    test-results/runs/2026-11-26T00-57-50-588Z-dev/artifacts/visitor-showcase-a-client--16e4a-e-project-shows-all-CH-003--desktop/trace.zip
    Usage:

        npx playwright show-trace test-results/runs/2026-11-26T00-57-50-588Z-dev/artifacts/visitor-showcase-a-client--16e4a-e-project-shows-all-CH-003--desktop/trace.zip

    ────────────────────────────────────────────────────────────────────────────────────────────────

  2) [phone] › e2e/visitor-showcase.spec.ts:74:1 › a client moves through a showcase carousel, opens the centre project, shows all (CH-003) 

    Error: expect(locator).toHaveCount(expected) failed

    Locator:  getByTestId('public-showcase-projects').locator('li')
    Expected: 5
    Received: 0
    Timeout:  10000ms

    Call log:
      - Expect "toHaveCount" getByTestId('public-showcase-projects').locator('li') with timeout 10000ms
      - waiting for getByTestId('public-showcase-projects').locator('li')
        24 × locator resolved to 0 elements
           - unexpected value "0"


      223 |   await expect(client).toHaveURL(new RegExp(`${five}\\?view=all$`))
      224 |   await expect(client.getByTestId('public-view-all')).toHaveAttribute('aria-pressed', 'true')
    > 225 |   await expect(client.getByTestId('public-showcase-projects').locator('li')).toHaveCount(5)
          |                                                                              ^
      226 |   await expect(carousel).toHaveCount(0)
      227 |   expect(await client.evaluate(() => history.length)).toBe(entries)
      228 |   expect(await noHorizontalScroll(client)).toBe(true)
        at /Users/pedram/Desktop/PROJECT/Gullio/prodmee-platform/web/e2e/visitor-showcase.spec.ts:225:78

    attachment #1: screenshot (image/png) ──────────────────────────────────────────────────────────
    test-results/runs/2026-11-26T00-57-50-588Z-dev/artifacts/visitor-showcase-a-client--16e4a-e-project-shows-all-CH-003--phone/test-failed-1.png
    ────────────────────────────────────────────────────────────────────────────────────────────────

    attachment #2: screenshot (image/png) ──────────────────────────────────────────────────────────
    test-results/runs/2026-11-26T00-57-50-588Z-dev/artifacts/visitor-showcase-a-client--16e4a-e-project-shows-all-CH-003--phone/test-failed-2.png
    ────────────────────────────────────────────────────────────────────────────────────────────────

    Error Context: test-results/runs/2026-11-26T00-57-50-588Z-dev/artifacts/visitor-showcase-a-client--16e4a-e-project-shows-all-CH-003--phone/error-context.md

    attachment #4: trace (application/zip) ─────────────────────────────────────────────────────────
    test-results/runs/2026-11-26T00-57-50-588Z-dev/artifacts/visitor-showcase-a-client--16e4a-e-project-shows-all-CH-003--phone/trace.zip
    Usage:

        npx playwright show-trace test-results/runs/2026-11-26T00-57-50-588Z-dev/artifacts/visitor-showcase-a-client--16e4a-e-project-shows-all-CH-003--phone/trace.zip

    ────────────────────────────────────────────────────────────────────────────────────────────────

  2 failed
    [desktop] › e2e/visitor-showcase.spec.ts:74:1 › a client moves through a showcase carousel, opens the centre project, shows all (CH-003) 
    [phone] › e2e/visitor-showcase.spec.ts:74:1 › a client moves through a showcase carousel, opens the centre project, shows all (CH-003) 
  4 passed (52.3s)

e2e: exit 1; full output, results and failure traces in web/test-results/runs/2026-11-26T00-57-50-588Z-dev
```

