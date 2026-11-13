# P1-03 break-reverts

Status: Complete (local BR1–BR14, BR16–BR22; CI BR15) · 2026-11-12 · Author: Claude Code ·
Branch `chunk/p1-03-shell`

Method (STANDARDS §4.1):
- **The runner.** A Python runner (scratchpad, not committed) replaces one exact string per
  mutation and asserts it occurs once. It runs the named check, restores the file with
  `git checkout --` and shows the clean diff. `exit=` is the check's own exit code.
- **When each ran.**
  - BR1–BR14 and BR16 ran on the tree of `1041479`, staged.
  - BR17 and BR18 ran on the tree of `e25b9f9`.
  - BR15 ran on GitHub on a scratch branch, since deleted.

## Summary

| # | Claim protected | Mutation | Failing check | Result |
|---|---|---|---|---|
| BR1 | Tokens only: no raw colour | `background: #181e2a` in `PmCard` | Stylelint `color-no-hex` | **Failed as expected** |
| BR2 | Tokens only: no raw px | `padding: 18px` in `PmCard` | Stylelint `unit-disallowed-list` | **Failed as expected** |
| BR3 | AA contrast (P5) | `--text3` back to #5c6676 | `tokens.spec.ts` (2 tests) and Playwright axe `color-contrast: p, label, a` | **Failed as expected** |
| BR4 | Dialogs trap focus | `PmDialog` non-modal (`:modal="false"`) | `traps focus…` (focus moved outside does not come back) | **Failed as expected** after the test fix (note 1) |
| BR5 | Escape closes dialogs | `@escape-key-down` → `preventDefault()` | e2e `team.spec.ts` (Escape on the invite dialog) | **Failed as expected** after moving the check to Playwright (note 1) |
| BR6 | Menus are real menus | `PmMenu` items as plain `div`s | `PmMenu` keyboard test; shell user-menu test | **Failed as expected** |
| BR7 | Only doors the user has | `DoorSwitcher` shown with one door | 2 shell tests | **Failed as expected** |
| BR8 | No gallery in production | the build-time `DEV` guard removed | `smoke-web.sh`: "dist/ contains the component gallery". The router test passes, as planned: it checks the runtime option | **Failed as expected** |
| BR9 | Nothing from another origin | a Google Fonts `@import` in `base.css` | `smoke-web.sh`: "dist/ references another origin" | **Failed as expected** |
| BR10 | No static inline styles | `style="color: red"` on Home | ESLint `vue/no-static-inline-styles` | **Failed as expected** |
| BR11 | Labels are tied to controls | `PmField` label without `for` | `PmField` tests and the login page axe check | **Failed as expected** |
| BR12 | EN/ES validation parity | the Spanish `regex` message removed | `TranslationsTest`, `ValidationMessagesTest` | **Failed as expected** |
| BR13 | Field messages follow the language | `SetLocaleFromRequest` removed | `validation field messages follow Accept-Language…` | **Failed as expected** |
| BR14 | The invitation is bound to its email, end to end | the invitee signs in as another account | e2e `team.spec.ts` (the accept page shows the wrong-email notice, not the offer) | **Failed as expected** |
| BR15 | The CI e2e job can fail | BR3 pushed on a scratch branch | CI `e2e` red (`color-contrast`); `web` red too (`tokens.spec.ts`) | **Failed as expected** (run URL below) |
| BR16 | F4: Cancel has the first focus | `initial-focus` removed from `PmConfirm` | `PmConfirm resolves…` (focus check) | **Failed as expected** |
| BR17 | The e2e API reads no `api/.env` | one `AWS_*` value removed from `web/e2e/env.ts` | e2e `switch company` (desktop and phone): `503 /api/v1/health`, exactly as the first CI run | **Failed as expected** |
| BR18 | The empty environment file is really used | `PRODMEE_ENVIRONMENT_FILE` removed too | the seed proof test: the environment file was `api/.env` | **Failed as expected** |
| BR19 | F5: the menu's styles reach the menu | `PmMenu` styles `scoped` again (the walk's defect) | e2e `switch company`, desktop and phone: `user menu background is opaque (rgba(0, 0, 0, 0))` | **Failed as expected** |
| BR20 | F6: the menu has an opaque surface | `background` removed from `.pm-menu` | the same assertion, desktop and phone | **Failed as expected** |
| BR21 | F5: a menu opened in the phone drawer is above it | `--z-dropdown` back to 1100 | e2e phone: `user menu is on top at every point` (10 points hit the nav beneath) | **Failed as expected** |
| BR22 | F6: the menu does not lie over its trigger | `side-offset` 6 → −40 | e2e desktop and phone: `user menu does not cover its trigger` | **Failed as expected** |

## Notes

1. **BR4 and BR5 first passed: the tests were weaker than they claimed.**
   - **BR4.** Reka loops Tab inside a non-modal dialog too, so "Tab from the last element wraps"
     could not tell trapped from untrapped. The spec now moves focus outside while the dialog is
     open and expects it back.
   - **BR5.** In jsdom the dialog closed on Escape even with `preventDefault` on Reka's
     escape event; the handler was never called. I did not find which path closes it there. The
     Escape check therefore moved to Playwright (a real browser), where the mutation keeps the
     dialog open and the test fails. The jsdom spec still presses Escape, but only Playwright proves
     the claim. This is recorded as an honest limit in the review.

   Both fixes were committed as `1041479` and both mutations rerun in the log below.
2. **BR3 in e2e** fails in the `setup` project: the login page is the first axe check, and the
   dependent projects do not run. Rule ids: `color-contrast` only.
3. **BR17's control** was planned as "with `.env` borrowing restored, BR17 passes". The new seed
   proof test fails first instead (BR18). That is stronger: a run that borrows `api/.env` cannot get
   past the seed step.

## BR15 — CI proof (P12)

- **Baseline:** the chunk tip `e25b9f9` unchanged, on `scratch/p1-03-e2e-proof-2`:
  https://github.com/pedram-kh/prodmee-platform/actions/runs/43326186350, **all five jobs green**.
  - `api` 1 m 15 s
  - `contract` 1 m 39 s
  - `web` 2 m 03 s
  - `image` 2 m 32 s
  - `e2e` 2 m 46 s (a cold Chromium install on a new branch)
- **BR3 applied** (`63c4fbd`, scratch only):
  https://github.com/pedram-kh/prodmee-platform/actions/runs/43326671095.
  - `e2e` red: `color-contrast: p, label, a` in `auth.setup.ts`.
  - `web` red: `tokens.spec.ts`, 2 failed.
  - `api`, `contract` and `image` green.
- **Cleanup:** the scratch branch and the local temporary branch were deleted.
- **An earlier baseline,** `scratch/p1-03-e2e-proof` at `1041479`
  (https://github.com/pedram-kh/prodmee-platform/actions/runs/43303386520), was **red**: e2e
  `switch company` hit `503 /api/v1/health`, because the e2e API had no S3 settings in CI. Locally
  it had borrowed them from `api/.env`. Work stopped there (C3), and the fix is `e25b9f9`. That
  branch is deleted too.

## Log (verbatim): BR1–BR14, BR16

```text
## BR1 — a hex colour in a component style
mutated web/src/shared/design-system/PmCard.vue
$ git diff --stat -- api web scripts
 web/src/shared/design-system/PmCard.vue | 2 +-
 1 file changed, 1 insertion(+), 1 deletion(-)
exit=0

$ cd web && npx stylelint src/shared/design-system/PmCard.vue 2>&1
  20:15  ✖  Disallowed hex color "#181e2a"  color-no-hex
✖ 1 problem (1 error, 0 warnings)
exit=2

$ git checkout -- web/src/shared/design-system/PmCard.vue
exit=0

$ git diff --stat -- api web scripts && git status --short -- api web scripts | grep -v "^[AM]  " || true
exit=0

## BR2 — a raw px padding in a component
mutated web/src/shared/design-system/PmCard.vue
$ git diff --stat -- api web scripts
 web/src/shared/design-system/PmCard.vue | 2 +-
 1 file changed, 1 insertion(+), 1 deletion(-)
exit=0

$ cd web && npx stylelint src/shared/design-system/PmCard.vue 2>&1
  23:14  ✖  Disallowed unit "px"  unit-disallowed-list
✖ 1 problem (1 error, 0 warnings)
exit=2

$ git checkout -- web/src/shared/design-system/PmCard.vue
exit=0

$ git diff --stat -- api web scripts && git status --short -- api web scripts | grep -v "^[AM]  " || true
exit=0

## BR3 — --text3 back to the prototype value #5c6676
mutated web/src/shared/design-system/tokens.css
$ git diff --stat -- api web scripts
 web/src/shared/design-system/tokens.css | 2 +-
 1 file changed, 1 insertion(+), 1 deletion(-)
exit=0

$ cd web && npx vitest run src/shared/design-system/tokens.spec.ts 2>&1
     × every colour pair used for text meets WCAG AA 3ms
     × the prototype values are kept except the two lifted for contrast (P5) 1ms
⎯⎯⎯⎯⎯⎯⎯ Failed Tests 2 ⎯⎯⎯⎯⎯⎯⎯
 FAIL  src/shared/design-system/tokens.spec.ts > design tokens > every colour pair used for text meets WCAG AA
AssertionError: expected [ '--text3 on --bg: 3.35', …(3) ] to deeply equal []
 FAIL  src/shared/design-system/tokens.spec.ts > design tokens > the prototype values are kept except the two lifted for contrast (P5)
AssertionError: expected '#5c6676' to be '#8a919e' // Object.is equality
      Tests  2 failed | 2 passed (4)
exit=1

$ cd web && npx playwright test --project=desktop 2>&1
  ✓  1 [seed] › e2e/seed.setup.ts:6:1 › seed a fresh database with one owner per project and two companies each (1.5s)
  ✘  2 [setup] › e2e/auth.setup.ts:8:3 › sign in by code (desktop owner) (337ms)
  ✘  3 [setup] › e2e/auth.setup.ts:8:3 › sign in by code (phone owner) (384ms)
    Error: expect(received).toEqual(expected) // deep equality
    - Expected  - 1
    + Received  + 3
    test-results/auth.setup.ts-sign-in-by-code-desktop-owner--setup/test-failed-1.png
    Error: expect(received).toEqual(expected) // deep equality
    - Expected  - 1
    + Received  + 3
    test-results/auth.setup.ts-sign-in-by-code-phone-owner--setup/test-failed-1.png
  2 failed
  2 did not run
  1 passed (6.2s)
exit=1

$ git checkout -- web/src/shared/design-system/tokens.css
exit=0

$ git diff --stat -- api web scripts && git status --short -- api web scripts | grep -v "^[AM]  " || true
exit=0

## BR4 — PmDialog without its focus trap (non-modal)
mutated web/src/shared/design-system/PmDialog.vue
$ git diff --stat -- api web scripts
 web/src/shared/design-system/PmDialog.vue | 2 +-
 1 file changed, 1 insertion(+), 1 deletion(-)
exit=0

$ cd web && npx vitest run src/shared/design-system/PmDialog.spec.ts 2>&1
     × traps focus, closes on Escape and on the scrim, and returns focus to the opener 1071ms
⎯⎯⎯⎯⎯⎯⎯ Failed Tests 1 ⎯⎯⎯⎯⎯⎯⎯
 FAIL  src/shared/design-system/PmDialog.spec.ts > PmDialog > traps focus, closes on Escape and on the scrim, and returns focus to the opener
AssertionError: expected false to be true // Object.is equality
      Tests  1 failed | 1 passed (2)
exit=1

$ git checkout -- web/src/shared/design-system/PmDialog.vue
exit=0

$ git diff --stat -- api web scripts && git status --short -- api web scripts | grep -v "^[AM]  " || true
exit=0

## BR5 — PmDialog ignores Escape
mutated web/src/shared/design-system/PmDialog.vue
$ git diff --stat -- api web scripts
 web/src/shared/design-system/PmDialog.vue | 1 +
 1 file changed, 1 insertion(+)
exit=0

$ cd web && npx playwright test --project=desktop 2>&1
  ✓  1 [seed] › e2e/seed.setup.ts:6:1 › seed a fresh database with one owner per project and two companies each (1.5s)
  ✓  2 [setup] › e2e/auth.setup.ts:8:3 › sign in by code (desktop owner) (2.5s)
  ✓  3 [setup] › e2e/auth.setup.ts:8:3 › sign in by code (phone owner) (1.4s)
  ✓  4 [desktop] › e2e/switch-company.spec.ts:4:1 › switch company (709ms)
  ✘  5 [desktop] › e2e/team.spec.ts:17:1 › invite, accept in a second browser, change a role, disable (10.5s)
    Error: expect(locator).toBeHidden() failed
    Expected: hidden
    Received: visible
    test-results/team-invite-accept-in-a-second-browser-change-a-role-disable-desktop/test-failed-1.png
  1 failed
  4 passed (20.6s)
exit=1

$ git checkout -- web/src/shared/design-system/PmDialog.vue
exit=0

$ git diff --stat -- api web scripts && git status --short -- api web scripts | grep -v "^[AM]  " || true
exit=0

## BR6 — PmMenu items rebuilt as plain divs (no menu roles or keys)
mutated web/src/shared/design-system/PmMenu.vue
mutated web/src/shared/design-system/PmMenu.vue
$ git diff --stat -- api web scripts
 web/src/shared/design-system/PmMenu.vue | 4 ++--
 1 file changed, 2 insertions(+), 2 deletions(-)
exit=0

$ cd web && npx vitest run src/shared/design-system/PmMenu.spec.ts src/shared/layout/AppShell.spec.ts 2>&1
     × opens from the keyboard, arrow keys move, Enter selects, Escape closes 60ms
     × the user menu shows the email, switches language and signs out from the keyboard 22ms
⎯⎯⎯⎯⎯⎯⎯ Failed Tests 2 ⎯⎯⎯⎯⎯⎯⎯
 FAIL  src/shared/design-system/PmMenu.spec.ts > PmMenu > opens from the keyboard, arrow keys move, Enter selects, Escape closes
AssertionError: expected [] to deeply equal [ 'English', 'Español', 'Sign out' ]
 FAIL  src/shared/layout/AppShell.spec.ts > AppShell > the user menu shows the email, switches language and signs out from the keyboard
AssertionError: expected "vi.fn()" to be called with arguments: [ { locale: 'es' } ]
      Tests  2 failed | 6 passed (8)
exit=1

$ git checkout -- web/src/shared/design-system/PmMenu.vue
exit=0

$ git diff --stat -- api web scripts && git status --short -- api web scripts | grep -v "^[AM]  " || true
exit=0

## BR7 — DoorSwitcher shown with one door
mutated web/src/shared/layout/DoorSwitcher.vue
$ git diff --stat -- api web scripts
 web/src/shared/layout/DoorSwitcher.vue | 2 +-
 1 file changed, 1 insertion(+), 1 deletion(-)
exit=0

$ cd web && npx vitest run src/shared/layout/AppShell.spec.ts 2>&1
     × renders nothing with one door and lists the other doors with two 12ms
     × shows the logo, the company switcher, the user and only Home and Team, with no door switch 19ms
⎯⎯⎯⎯⎯⎯⎯ Failed Tests 2 ⎯⎯⎯⎯⎯⎯⎯
 FAIL  src/shared/layout/AppShell.spec.ts > DoorSwitcher > renders nothing with one door and lists the other doors with two
AssertionError: expected true to be false // Object.is equality
 FAIL  src/shared/layout/AppShell.spec.ts > AppShell > shows the logo, the company switcher, the user and only Home and Team, with no door switch
AssertionError: expected true to be false // Object.is equality
      Tests  2 failed | 5 passed (7)
exit=1

$ git checkout -- web/src/shared/layout/DoorSwitcher.vue
exit=0

$ git diff --stat -- api web scripts && git status --short -- api web scripts | grep -v "^[AM]  " || true
exit=0

## BR8 — the gallery route without its build-time DEV guard
mutated web/src/router/index.ts
$ git diff --stat -- api web scripts
 web/src/router/index.ts | 2 +-
 1 file changed, 1 insertion(+), 1 deletion(-)
exit=0

$ cd web && npx vitest run src/router/router.spec.ts 2>&1
      Tests  6 passed (6)
exit=0

$ scripts/smoke-web.sh 2>&1
PASS  build: 40 files in dist/
PASS  CSP meta tag present and strict: "default-src 'self'; script-src 'self'; style-src 'self'; img-src 'self' data:; font-src 'self'; connect-src 'self'; base-uri 'self'; form-action 'self'; object-src 'none'"
PASS  referrer policy: no-referrer
FAIL  dist/ contains the component gallery
exit=1

$ git checkout -- web/src/router/index.ts
exit=0

$ git diff --stat -- api web scripts && git status --short -- api web scripts | grep -v "^[AM]  " || true
exit=0

## BR9 — a Google Fonts @import in base.css
mutated web/src/shared/design-system/base.css
$ git diff --stat -- api web scripts
 web/src/shared/design-system/base.css | 1 +
 1 file changed, 1 insertion(+)
exit=0

$ scripts/smoke-web.sh 2>&1
PASS  build: 36 files in dist/
PASS  CSP meta tag present and strict: "default-src 'self'; script-src 'self'; style-src 'self'; img-src 'self' data:; font-src 'self'; connect-src 'self'; base-uri 'self'; form-action 'self'; object-src 'none'"
PASS  referrer policy: no-referrer
PASS  no component gallery in the production build
FAIL  dist/ references another origin: dist/assets/index-F9pjgOUZ.css 
exit=1

$ git checkout -- web/src/shared/design-system/base.css
exit=0

$ git diff --stat -- api web scripts && git status --short -- api web scripts | grep -v "^[AM]  " || true
exit=0

## BR10 — a static style="color:red" in a template
mutated web/src/shared/home/HomePage.vue
$ git diff --stat -- api web scripts
 web/src/shared/home/HomePage.vue | 2 +-
 1 file changed, 1 insertion(+), 1 deletion(-)
exit=0

$ cd web && npx eslint src/shared/home/HomePage.vue 2>&1
  17:21  error  `style` attributes are forbidden  vue/no-static-inline-styles
✖ 1 problem (1 error, 0 warnings)
exit=1

$ git checkout -- web/src/shared/home/HomePage.vue
exit=0

$ git diff --stat -- api web scripts && git status --short -- api web scripts | grep -v "^[AM]  " || true
exit=0

## BR11 — PmField without for/id on its label
mutated web/src/shared/design-system/PmField.vue
$ git diff --stat -- api web scripts
 web/src/shared/design-system/PmField.vue | 2 +-
 1 file changed, 1 insertion(+), 1 deletion(-)
exit=0

$ cd web && npx vitest run src/shared/design-system/PmField.spec.ts src/shared/pages.a11y.spec.ts 2>&1
     × connects label, hint and error to the control 16ms
     × emit v-model updates 45ms
     × login 57ms
⎯⎯⎯⎯⎯⎯⎯ Failed Tests 3 ⎯⎯⎯⎯⎯⎯⎯
 FAIL  src/shared/pages.a11y.spec.ts > pages pass an axe check > login
AssertionError: expected [ 'label: #pm-field-v-0' ] to deeply equal []
 FAIL  src/shared/design-system/PmField.spec.ts > PmField > connects label, hint and error to the control
AssertionError: expected undefined to be 'pm-field-v-0' // Object.is equality
 FAIL  src/shared/design-system/PmField.spec.ts > PmInput, PmTextarea, PmSelect and PmCheckbox > emit v-model updates
AssertionError: expected [ …(2) ] to deeply equal []
      Tests  3 failed | 3 passed (6)
exit=1

$ git checkout -- web/src/shared/design-system/PmField.vue
exit=0

$ git diff --stat -- api web scripts && git status --short -- api web scripts | grep -v "^[AM]  " || true
exit=0

## BR12 — a key removed from lang/es/validation.php
mutated api/lang/es/validation.php
$ git diff --stat -- api web scripts
 api/lang/es/validation.php | 1 -
 1 file changed, 1 deletion(-)
exit=0

$ cd api && vendor/bin/pest --colors=never 'tests/Feature/TranslationsTest.php' 'tests/Feature/Platform/ValidationMessagesTest.php' 2>&1
   FAIL  Tests\Feature\TranslationsTest
  ⨯ backend translations have the same keys in every locale              0.05s  
   FAIL  Tests\Feature\Platform\ValidationMessagesTest
  ✓ validation field messages follow Accept-Language in English and Spa… 0.17s  
  ✓ validation messages in a company request are Spanish too             0.02s  
  ⨯ every rule used by a form request has an English and a Spanish mess… 0.01s  
   FAILED  Tests\Feature\TranslationsTest > backend translations have the sa…   
Failed asserting that two arrays are identical.
   FAILED  Tests\Feature\Platform\ValidationMessagesTest > every rule used b…   
  Failed asserting that two arrays are identical.
  Tests:    2 failed, 2 passed (143 assertions)
exit=1

$ git checkout -- api/lang/es/validation.php
exit=0

$ git diff --stat -- api web scripts && git status --short -- api web scripts | grep -v "^[AM]  " || true
exit=0

## BR13 — SetLocaleFromRequest removed from the API middleware
mutated api/bootstrap/app.php
$ git diff --stat -- api web scripts
 api/bootstrap/app.php | 1 -
 1 file changed, 1 deletion(-)
exit=0

$ cd api && vendor/bin/pest --colors=never '--filter=follow Accept-Language' 'tests/Feature/Platform/ValidationMessagesTest.php' 2>&1
   FAIL  Tests\Feature\Platform\ValidationMessagesTest
  ⨯ validation field messages follow Accept-Language in English and Spa… 0.19s  
   FAILED  Tests\Feature\Platform\ValidationMessagesTest > validation field…    
  Failed asserting that two strings are identical.
  Tests:    1 failed (4 assertions)
exit=1

$ git checkout -- api/bootstrap/app.php
exit=0

$ git diff --stat -- api web scripts && git status --short -- api web scripts | grep -v "^[AM]  " || true
exit=0

## BR14 — e2e: the invitee signs in under a different email (the accept must refuse)
mutated web/e2e/team.spec.ts
$ git diff --stat -- api web scripts
 web/e2e/team.spec.ts | 2 +-
 1 file changed, 1 insertion(+), 1 deletion(-)
exit=0

$ cd web && npx playwright test --project=desktop 2>&1
  ✓  1 [seed] › e2e/seed.setup.ts:6:1 › seed a fresh database with one owner per project and two companies each (1.5s)
  ✓  2 [setup] › e2e/auth.setup.ts:8:3 › sign in by code (desktop owner) (2.5s)
  ✓  3 [setup] › e2e/auth.setup.ts:8:3 › sign in by code (phone owner) (1.4s)
  ✓  4 [desktop] › e2e/switch-company.spec.ts:4:1 › switch company (704ms)
  ✘  5 [desktop] › e2e/team.spec.ts:17:1 › invite, accept in a second browser, change a role, disable (13.1s)
    Error: expect(locator).toContainText(expected) failed
    Expected substring: "Acme Films"
    Error: element(s) not found
    test-results/team-invite-accept-in-a-second-browser-change-a-role-disable-desktop/test-failed-2.png
    test-results/team-invite-accept-in-a-second-browser-change-a-role-disable-desktop/test-failed-1.png
  1 failed
  4 passed (23.3s)
exit=1

$ git checkout -- web/e2e/team.spec.ts
exit=0

$ git diff --stat -- api web scripts && git status --short -- api web scripts | grep -v "^[AM]  " || true
exit=0

## BR16 — F4: PmConfirm without its initial focus on Cancel
mutated web/src/shared/design-system/PmConfirm.vue
$ git diff --stat -- api web scripts
 web/src/shared/design-system/PmConfirm.vue | 1 -
 1 file changed, 1 deletion(-)
exit=0

$ cd web && npx vitest run src/shared/design-system/PmDialog.spec.ts 2>&1
     × resolves true on confirm and false on cancel or Escape 6ms
⎯⎯⎯⎯⎯⎯⎯ Failed Tests 1 ⎯⎯⎯⎯⎯⎯⎯
 FAIL  src/shared/design-system/PmDialog.spec.ts > PmConfirm > resolves true on confirm and false on cancel or Escape
AssertionError: expected null to be 'confirm-cancel' // Object.is equality
      Tests  1 failed | 1 passed (2)
exit=1

$ git checkout -- web/src/shared/design-system/PmConfirm.vue
exit=0

$ git diff --stat -- api web scripts && git status --short -- api web scripts | grep -v "^[AM]  " || true
exit=0

```

## Log (verbatim): BR3 Playwright rule ids

```text
  ✘  2 [setup] › e2e/auth.setup.ts:8:3 › sign in by code (desktop owner) (371ms)
  ✘  3 [setup] › e2e/auth.setup.ts:8:3 › sign in by code (phone owner) (379ms)
    +   "color-contrast: p, label, a",
    test-results/auth.setup.ts-sign-in-by-code-desktop-owner--setup/test-failed-1.png
    +   "color-contrast: p, label, a",
    test-results/auth.setup.ts-sign-in-by-code-phone-owner--setup/test-failed-1.png
  2 failed
```

## Log (verbatim): BR17, BR18

```text
## BR17 — one AWS_* value removed from web/e2e/env.ts (the API reads no api/.env, so it is really missing)
mutated web/e2e/env.ts
$ git diff --stat -- web
 web/e2e/env.ts | 1 -
 1 file changed, 1 deletion(-)
exit=0

$ cd web && npx playwright test 2>&1
  ✓  1 [seed] › e2e/seed.setup.ts:6:1 › the e2e API reads no .env file: only the empty environment file and the variables set (154ms)
  ✓  2 [seed] › e2e/seed.setup.ts:13:1 › seed a fresh database with one owner per project and two companies each (1.6s)
  ✓  3 [setup] › e2e/auth.setup.ts:8:3 › sign in by code (desktop owner) (1.5s)
  ✓  4 [setup] › e2e/auth.setup.ts:8:3 › sign in by code (phone owner) (922ms)
  ✘  5 [desktop] › e2e/switch-company.spec.ts:4:1 › switch company (862ms)
  ✓  6 [desktop] › e2e/team.spec.ts:17:1 › invite, accept in a second browser, change a role, disable (4.3s)
  ✘  7 [phone] › e2e/switch-company.spec.ts:4:1 › switch company (821ms)
  ✓  8 [phone] › e2e/team.spec.ts:17:1 › invite, accept in a second browser, change a role, disable (4.4s)
    Error: expect(received).toEqual(expected) // deep equality
    +   "503 http://127.0.0.1:5189/api/v1/health",
    Error: expect(received).toEqual(expected) // deep equality
    +   "503 http://127.0.0.1:5189/api/v1/health",
  2 failed
  6 passed (19.4s)
exit=1

## Control — the same mutation, with the empty-file switch also removed (the old behaviour)
mutated web/e2e/env.ts
$ git diff --stat -- web
 web/e2e/env.ts | 2 --
 1 file changed, 2 deletions(-)
exit=0

$ cd web && npx playwright test 2>&1
  ✘  1 [seed] › e2e/seed.setup.ts:6:1 › the e2e API reads no .env file: only the empty environment file and the variables set (152ms)
  ✓  2 [seed] › e2e/seed.setup.ts:13:1 › seed a fresh database with one owner per project and two companies each (1.5s)
    Error: /Users/pedram/Desktop/PROJECT/Gullio/prodmee-platform/api/.env
  1 failed
  6 did not run
  1 passed (5.2s)
exit=1

$ git checkout -- web/e2e/env.ts
exit=0

$ git diff --stat -- web && git status --short -- web | grep -v "^[AM]  " || true
exit=0

```

## Log (verbatim): BR19–BR22 (walk fixes, run on the staged walk-fix tree)

```text
=== BR19: F5: the menu styles reach the menu (scoped again, the original defect)
--- mutation: src/shared/design-system/PmMenu.vue
diff --git a/web/src/shared/design-system/PmMenu.vue b/web/src/shared/design-system/PmMenu.vue
index 9e2ca4c..1e172d5 100644
--- a/web/src/shared/design-system/PmMenu.vue
+++ b/web/src/shared/design-system/PmMenu.vue
@@ -58,7 +58,7 @@ const emit = defineEmits<{ select: [key: string] }>()
   attribute on that wrapper, not on the element that carries .pm-menu, so scoped rules never matched
   and the open menu had no surface or layer. The pm-menu class names are unique to this component.
 -->
-<style>
+<style scoped>
 .pm-menu {
   z-index: var(--z-dropdown);
   min-width: var(--sidebar-w);
$ npm run e2e
  ✓  1 [seed] › e2e/seed.setup.ts:6:1 › the e2e API reads no .env file: only the empty environment file and the variables set (153ms)
  ✓  2 [seed] › e2e/seed.setup.ts:13:1 › seed a fresh database with one owner per project and two companies each (1.5s)
  ✓  3 [setup] › e2e/auth.setup.ts:8:3 › sign in by code (desktop owner) (1.5s)
  ✓  4 [setup] › e2e/auth.setup.ts:8:3 › sign in by code (phone owner) (1.4s)
  ✘  5 [desktop] › e2e/switch-company.spec.ts:4:1 › switch company (470ms)
  ✓  6 [desktop] › e2e/team.spec.ts:18:1 › invite, accept in a second browser, change a role, disable (3.9s)
  ✘  7 [phone] › e2e/switch-company.spec.ts:4:1 › switch company (549ms)
  ✓  8 [phone] › e2e/team.spec.ts:18:1 › invite, accept in a second browser, change a role, disable (4.5s)
    Error: user menu background is opaque (rgba(0, 0, 0, 0))
    Expected: 1
    Received: 0
    test-results/switch-company-switch-company-desktop/test-failed-1.png
    Error: user menu background is opaque (rgba(0, 0, 0, 0))
    Expected: 1
    Received: 0
    test-results/switch-company-switch-company-phone/test-failed-1.png
  2 failed
  6 passed (18.8s)
e2e exit=non-zero (failed)
$ git diff --stat (after restore)

=== BR20: F6: the menu has an opaque surface (background removed)
--- mutation: src/shared/design-system/PmMenu.vue
diff --git a/web/src/shared/design-system/PmMenu.vue b/web/src/shared/design-system/PmMenu.vue
index 9e2ca4c..09b86a0 100644
--- a/web/src/shared/design-system/PmMenu.vue
+++ b/web/src/shared/design-system/PmMenu.vue
@@ -65,7 +65,6 @@ const emit = defineEmits<{ select: [key: string] }>()
   padding: var(--sp-2);
   border: var(--hairline) solid var(--border2);
   border-radius: var(--r-md);
-  background: var(--card2);
   box-shadow: var(--shadow-pop);
 }
 .pm-menu__heading {
$ npm run e2e
  ✓  1 [seed] › e2e/seed.setup.ts:6:1 › the e2e API reads no .env file: only the empty environment file and the variables set (153ms)
  ✓  2 [seed] › e2e/seed.setup.ts:13:1 › seed a fresh database with one owner per project and two companies each (1.5s)
  ✓  3 [setup] › e2e/auth.setup.ts:8:3 › sign in by code (desktop owner) (1.5s)
  ✓  4 [setup] › e2e/auth.setup.ts:8:3 › sign in by code (phone owner) (1.4s)
  ✘  5 [desktop] › e2e/switch-company.spec.ts:4:1 › switch company (470ms)
  ✓  6 [desktop] › e2e/team.spec.ts:18:1 › invite, accept in a second browser, change a role, disable (3.9s)
  ✘  7 [phone] › e2e/switch-company.spec.ts:4:1 › switch company (551ms)
  ✓  8 [phone] › e2e/team.spec.ts:18:1 › invite, accept in a second browser, change a role, disable (4.3s)
    Error: user menu background is opaque (rgba(0, 0, 0, 0))
    Expected: 1
    Received: 0
    test-results/switch-company-switch-company-desktop/test-failed-1.png
    Error: user menu background is opaque (rgba(0, 0, 0, 0))
    Expected: 1
    Received: 0
    test-results/switch-company-switch-company-phone/test-failed-1.png
  2 failed
  6 passed (18.6s)
e2e exit=non-zero (failed)
$ git diff --stat (after restore)

=== BR21: F5: a menu opened in the phone drawer is above it (dropdown layer back to 1100)
--- mutation: src/shared/design-system/tokens.css
diff --git a/web/src/shared/design-system/tokens.css b/web/src/shared/design-system/tokens.css
index fe1ceee..374d784 100644
--- a/web/src/shared/design-system/tokens.css
+++ b/web/src/shared/design-system/tokens.css
@@ -116,7 +116,7 @@
   --z-drawer: 1200;
   --z-menu-button: 1300;
   --z-dialog: 1400;
-  --z-dropdown: 1500;
+  --z-dropdown: 1100;
   --z-toast: 2000;
 
   /* Motion */
$ npm run e2e
  ✓  1 [seed] › e2e/seed.setup.ts:6:1 › the e2e API reads no .env file: only the empty environment file and the variables set (152ms)
  ✓  2 [seed] › e2e/seed.setup.ts:13:1 › seed a fresh database with one owner per project and two companies each (1.5s)
  ✓  3 [setup] › e2e/auth.setup.ts:8:3 › sign in by code (desktop owner) (1.5s)
  ✓  4 [setup] › e2e/auth.setup.ts:8:3 › sign in by code (phone owner) (1.4s)
  ✓  5 [desktop] › e2e/switch-company.spec.ts:4:1 › switch company (954ms)
  ✓  6 [desktop] › e2e/team.spec.ts:18:1 › invite, accept in a second browser, change a role, disable (3.9s)
  ✘  7 [phone] › e2e/switch-company.spec.ts:4:1 › switch company (549ms)
  ✓  8 [phone] › e2e/team.spec.ts:18:1 › invite, accept in a second browser, change a role, disable (3.9s)
    Error: user menu is on top at every point
    - Expected  -  1
    + Received  + 12
    - Array []
    + Array [
    +   "25,200 → P.nav__section",
    +   "25,266 → SPAN.sb__fill",
    +   "25,331 → SPAN.sb__fill",
    +   "124,200 → P.nav__section",
    +   "124,266 → SPAN.sb__fill",
    +   "124,331 → SPAN.sb__fill",
    +   "223,200 → P.nav__section",
    +   "223,266 → SPAN.sb__fill",
    +   "223,331 → SPAN.sb__fill",
    +   "128,230 → A.router-link-active nav__item--active nav__item",
    + ]
    test-results/switch-company-switch-company-phone/test-failed-1.png
  1 failed
  7 passed (18.4s)
e2e exit=non-zero (failed)
$ git diff --stat (after restore)

=== BR22: F6: the menu does not lie over its trigger (offset pulled up over the user row)
--- mutation: src/shared/design-system/PmMenu.vue
diff --git a/web/src/shared/design-system/PmMenu.vue b/web/src/shared/design-system/PmMenu.vue
index 9e2ca4c..c8e62d1 100644
--- a/web/src/shared/design-system/PmMenu.vue
+++ b/web/src/shared/design-system/PmMenu.vue
@@ -34,7 +34,7 @@ const emit = defineEmits<{ select: [key: string] }>()
       <slot name="trigger" />
     </DropdownMenuTrigger>
     <DropdownMenuPortal>
-      <DropdownMenuContent class="pm-menu" :align="align ?? 'start'" :side-offset="6">
+      <DropdownMenuContent class="pm-menu" :align="align ?? 'start'" :side-offset="-40">
         <DropdownMenuLabel v-if="heading" class="pm-menu__heading">{{ heading }}</DropdownMenuLabel>
         <template v-for="item in items" :key="item.key">
           <DropdownMenuSeparator v-if="item.separatorBefore" class="pm-menu__separator" />
$ npm run e2e
  ✓  1 [seed] › e2e/seed.setup.ts:6:1 › the e2e API reads no .env file: only the empty environment file and the variables set (152ms)
  ✓  2 [seed] › e2e/seed.setup.ts:13:1 › seed a fresh database with one owner per project and two companies each (1.5s)
  ✓  3 [setup] › e2e/auth.setup.ts:8:3 › sign in by code (desktop owner) (1.5s)
  ✓  4 [setup] › e2e/auth.setup.ts:8:3 › sign in by code (phone owner) (1.4s)
  ✘  5 [desktop] › e2e/switch-company.spec.ts:4:1 › switch company (470ms)
  ✓  6 [desktop] › e2e/team.spec.ts:18:1 › invite, accept in a second browser, change a role, disable (3.9s)
  ✘  7 [phone] › e2e/switch-company.spec.ts:4:1 › switch company (550ms)
  ✓  8 [phone] › e2e/team.spec.ts:18:1 › invite, accept in a second browser, change a role, disable (4.5s)
    Error: user menu does not cover its trigger
    Expected: false
    Received: true
    test-results/switch-company-switch-company-desktop/test-failed-1.png
    Error: user menu does not cover its trigger
    Expected: false
    Received: true
    test-results/switch-company-switch-company-phone/test-failed-1.png
  2 failed
  6 passed (18.8s)
e2e exit=non-zero (failed)
$ git diff --stat (after restore)

```
