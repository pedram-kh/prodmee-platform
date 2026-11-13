# P1-03 App shell and design system — review

Status: **Cleared — walk passed** (2026-11-13; walk: `P1-03-walk.md`; first walk at `9a09887` found
F5 in W3, re-walk at `ee7062c` passed W3 and W7) · Branch: `chunk/p1-03-shell` · **Chunk branch CI: all five jobs green at `f94761c`**:
https://github.com/pedram-kh/prodmee-platform/actions/runs/43335654023 · Pushed after
clearance (`chunk/p1-03-shell`, then `main` by fast-forward after a green run at that exact commit,
TD-008) · Commits:
- `a515a83` inventory and plan;
- `49f71a4` feature, S1–S6;
- `5e34a0c` review fixes F1–F4;
- `1041479` dialog tests strengthened (BR4, BR5);
- `e25b9f9` e2e environment fix;
- `9a09887` docs (S7);
- `ee7062c` walk fixes (F5–F7);
- `P1-03: walk and clearance`, then the CI-run docs commit.

**CI proof (P12), on deleted scratch branches:**
- baseline at `e25b9f9`, all five jobs green:
  https://github.com/pedram-kh/prodmee-platform/actions/runs/43326186350
- BR3 applied, `e2e` red:
  https://github.com/pedram-kh/prodmee-platform/actions/runs/43326671095

PROD-DATA RISK: NONE — no environment exists; no migration; no data command. Local runs used the
throwaway `prodmee_test`, `prodmee_smoke` and `prodmee_e2e` databases only.

## What shipped

- **Tokens (D3):** `web/src/shared/design-system/tokens.css` is the only file with raw values:
  colours, type scale, spacing, radii, shadows, layers and sizes. Two text colours are lifted for AA
  (P5).
  - Stylelint rejects hex, colour functions, named colours and `px` everywhere else. It also
    requires tokens for `z-index`, `font-weight`, `font-family`, `line-height` and
    `letter-spacing`.
  - ESLint `vue/no-static-inline-styles`.
  - One breakpoint, `@media (max-width: 760px)` (a literal, since CSS cannot use a variable there).
- **Fonts:** Inter and JetBrains Mono, self-hosted through `@fontsource-variable`. Vite never inlines
  them (`assetsInlineLimit`), so the strict CSP holds; `smoke-web.sh` checks there is no `data:` font
  and no remote URL.
- **Components (D4, P6):** 21 `Pm*` components in `web/src/shared/design-system/`, covered by eight
  Vitest spec files, each with an axe check (`PmIcon` only through the components that use it):
  - Avatar, Badge, Button, Card, Checkbox, Confirm, Dialog, EmptyState, Field, Icon, Input, Menu;
  - Notice, PageHeader, Select, Skeleton, Spinner, Table, Tabs, Textarea, Toaster.

  Dialog, Menu and Tabs are built on Reka UI 2.11.0; the icons are `@lucide/vue` 1.72.0.
- **Gallery (D8, P13):** `/_gallery`, development only. It is behind the build-time
  `import.meta.env.DEV`, and `smoke-web.sh` proves it is absent from `dist/`.
- **Shell (D5, P1):** `web/src/shared/layout/`.
  - The sidebar holds the logo, the company switcher, the user row and nav (Home, Team), and System
    status at the foot.
  - The user row opens the account menu: email, English and Spanish, sign out.
  - A door switcher appears only with two or more doors, so never today.
  - At 760px and below, the sidebar is a modal drawer behind ☰ (Reka Dialog): focus is trapped,
    Escape and the backdrop close it, and focus returns to ☰.
  - A skip link leads to the content.
- **Pages (D6):** login, home, Team (members), accept invitation, status and "not in a company yet"
  are restyled. Behaviour is unchanged except for C2.
  - The login tagline is the prototype door gate's, verbatim (C1): **"One platform · three
    doors"**, in Spanish "Una plataforma · tres puertas".
  - Changing a role to or from owner asks first in `PmConfirm` (C2); other role changes stay direct.
- **API (D9):** `api/lang/{en,es}/validation.php` holds messages for every rule in use, plus
  attribute names. The `fields` messages follow Accept-Language, which closes TD-018.
- **End to end (D10, P9–P11):** Playwright 1.65.0 with the projects `seed`, `setup`, `desktop` (EN)
  and `phone` (375px, ES).
  - It runs against the production build (with its CSP), a real API, a queue worker and Mailpit.
  - It has its own ports (API 8019, web 5189), database `prodmee_e2e` and Redis DBs 11/12.
  - Every page is checked for console errors, page errors, 5xx responses, CSP violations and
    WCAG 2.1 AA (axe).
  - The CI job is `e2e`.
- **No `api/.env` in test runners:** the e2e API, worker and seed, and `composer openapi`, load
  `api/tests/environment.empty` through `PRODMEE_ENVIRONMENT_FILE` (`api/bootstrap/app.php`), the
  same file Pest uses. The first seed test asserts it on every run. See "The e2e environment fix"
  below.

## Decisions and how each was met

| | Decision | Met by | Evidence |
|---|---|---|---|
| D1 | Branch, nothing pushed | `chunk/p1-03-shell`; only scratch branches (deleted) were pushed, under P12 | `git log origin/main` = `83298b9` |
| D2 | The prototype is the target | Palette, sizes, sidebar, header, drawer from vJul23; differences listed under Deviations | screenshots, `prototype-*.png` beside them |
| D3 | One token file; lint; self-hosted fonts; strict CSP | `tokens.css`; Stylelint and ESLint rules; `@fontsource-variable` | BR1, BR2, BR9, BR10; `smoke-web.sh`; e2e CSP guard |
| D4 | Base components with Vitest | 21 `Pm*` components; eight spec files with axe | `npm run test`: 85 tests in 23 files |
| D5 | Shell: sidebar, switcher, user menu, doors only if held, nothing unbuilt | `AppShell`, `SidebarContent`, `UserMenu`, `NavMenu`, `DoorSwitcher` | shell specs; BR6, BR7 |
| D6 | Pages restyled, behaviour unchanged | Six pages on the components; P1-02 tests updated for markup only | `npm run test`; e2e |
| D7 | 375px; labels; focus; trap and Escape; keyboard menus and tabs; AA; automated check | axe in Vitest and in every e2e page; `tokens.spec.ts` computes every text/background ratio | BR3, BR4, BR5, BR6, BR11, BR16 |
| D8 | Gallery dev-only, absent from the build | the `DEV` guard; smoke check | BR8 |
| D9 | Field messages in EN and ES | `validation.php` both languages; `ValidationMessagesTest`, `TranslationsTest` | BR12, BR13 |
| D10 | Playwright flows, one command, CI job, desktop and phone | `npm run e2e`; job `e2e` | BR14, BR15, BR17, BR18; the CI runs above |
| D11 | Out of scope stays out | No endpoint, migration, profile, notification or theme | `git diff 83298b9 --stat -- api/routes api/database` is empty |

| Ruling | Met |
|---|---|
| P1 = A | Switcher and user row in the sidebar, as in the prototype |
| P2 = A | Reka UI 2.11.0 (Dialog, DropdownMenu, Tabs only) |
| P3 = A | `@lucide/vue` 1.72.0, through `PmIcon` |
| P4 = A | Plain scoped CSS; Stylelint 18.0.0 with `stylelint-declaration-strict-value` 1.13.0 |
| P5 = A | `--text3` #5c6676 → #8a919e; `--red-text` #de706c for red text; `--red` unchanged. `tokens.spec.ts` checks every pair ≥ 4.5:1 and that no other prototype value moved |
| P6 = A | `PmTextarea` and `PmIcon` added; the rest of inventory I3 deferred to the chunks that use it |
| P7 = A | Invite in a dialog; disable through `PmConfirm`; toasts for results |
| P8 = A | Nav and header "Team" / "Equipo"; the table caption is "Members" (F1) |
| P9 = A | Chromium only (TD-023) |
| P10 = A | Desktop in English, phone in Spanish; `PRODMEE_E2E_SWAP_LOCALES=1` swaps them, and was run for the screenshots |
| P11 = A | Own ports, database and Redis DBs |
| P12 = A | Scratch push after Claude cleared the workflow and Pedram gave his go; see "CI proof" |
| P13 = A | The gallery is in English only |
| P14 = A | The prototype's mark, `web/src/assets/prodmee-mark.png` |
| P15 = A | Server `fields` errors appear under the matching `PmField` |
| C1 | The tagline is the door gate's, verbatim (above) |
| C2 | `MembersPage` confirms to or from owner; Vitest (`MembersPage.spec.ts`) and e2e (`team.spec.ts`, cancel keeps "member") |
| C3 | Retries 0, workers 1, no sleeps or skips. Locally: three consecutive runs after `e25b9f9` (19.7 s, 18.6 s, 18.5 s) plus the board run (20.4 s), all 8 passed. On GitHub, `e2e` took 2 m 46 s, well under 6 minutes; installing Chromium dominates. No flake was seen |
| C4 | Rulings appended to `P1-03-plan.md` |

## Gate board (final, verbatim)

Run on the walk-fix tree (staged at the time, hence `9a09887` on the first line), with Node 26. It
now runs the e2e suite twice: against the production build (`npm run e2e`) and against the Vite dev
server (`npm run e2e:dev`). File: `docs/reviews/P1-03-gate-board.txt`.

```text
node v26.13.1, npm 11.20.0
$ git rev-parse --short HEAD && git status --short | grep -v '^[AM]  ' | head; true
9a09887
exit=0

$ cd api && composer test
  Tests:    285 passed (1285 assertions)
  Duration: 12.97s
exit=0

$ cd api && composer analyse
 [OK] No errors                                                                 

exit=0

$ cd api && composer format:check
{"tool":"pint","result":"passed"}exit=0

$ cd api && composer audit --no-dev
No security vulnerability advisories found.
exit=0

$ cd web && npm ci
npm warn install-scripts
npm warn install-scripts Run `npm install-scripts ls` to review, or `npm install-scripts approve <pkg>` to allow.
exit=0

$ cd web && npm run typecheck
> vue-tsc --build

exit=0

$ cd web && npm run lint
> eslint . && stylelint "**/*.{css,vue}"

exit=0

$ cd web && npm run format:check
All matched files use Prettier code style!
exit=0

$ cd web && npm run test
 Test Files  23 passed (23)
      Tests  85 passed (85)
exit=0

$ cd web && npm run i18n:check
i18n:check passed: locales in /Users/pedram/Desktop/PROJECT/Gullio/prodmee-platform/web/src/i18n have identical keys and no empty values.
exit=0

$ cd web && npm audit --omit=dev
found 0 vulnerabilities
exit=0

$ scripts/check-contract.sh
Contract check passed: api/openapi and web/src/api/generated match the code.
exit=0

$ cd web && npm run e2e
  8 passed (18.5s)
exit=0

$ cd web && npm run e2e:dev
  8 passed (19.0s)
exit=0

$ scripts/smoke-web.sh
PASS  build: 36 files in dist/
PASS  CSP meta tag present and strict: "default-src 'self'; script-src 'self'; style-src 'self'; img-src 'self' data:; font-src 'self'; connect-src 'self'; base-uri 'self'; form-action 'self'; object-src 'none'"
PASS  referrer policy: no-referrer
PASS  no component gallery in the production build
PASS  no remote URL in dist/index.html or dist/assets/*.css; 13 self-hosted font files
PASS  GET / -> 200, contains <div id="app">
PASS  GET /assets/index-CK8eQ3ge.js -> 200
PASS  GET /some/deep/link -> 200 index.html (SPA fallback)
exit=0

$ docker build -t prodmee-api:local api/
#25 DONE 0.0s
exit=0

$ scripts/smoke-image.sh prodmee-api:local
PASS  1. missing APP_KEY refused (exit 64): prodmee-entrypoint: refusing to start: required settings missing: APP_KEY
PASS  1c. missing WEB_URL refused (exit 64): prodmee-entrypoint: refusing to start: required settings missing: WEB_URL
PASS  1b. APP_DEBUG=true with APP_ENV=production refused (exit 64): prodmee-entrypoint: refusing to start: APP_DEBUG must be false when APP_ENV=production
PASS  2. migrate:  INFO Nothing to migrate. 
PASS  3. GET /api/v1/live -> 200 {"data":{"status":"ok"}}
PASS  3. GET /api/v1/health -> HTTP/1.1 200 OK {"data":{"status":"ok","checks":{"database":"ok","redis":"ok","storage":"ok"}}}
PASS  3. no X-Powered-By and no Server header
PASS  3. GET /api/v1/me without a token -> 401 {"error":{"code":"unauthenticated","message":"Sign in to continue."}}
PASS  4. GET /api/v1/health with Redis down -> 503 {"data":{"status":"failing","checks":{"database":"ok","redis":"failing","storage":"ok"}}}
PASS  4. no host, password or exception message in the response
PASS  4. GET /api/v1/live with Redis down -> 200
PASS  4. docker logs: [2026-11-13 00:01:58] production.WARNING: Health check failed {"check":"redis","exception":"RedisException","message":"Network is unreachable"} 
PASS  5. worker running after 5 s
PASS  6. runs as uid 10001
PASS  6. no HEALTHCHECK in the image ({"Test":["NONE"]})
PASS  6. no dev packages in vendor/
PASS  6. no .env, .env.example or docker/ build folder in /app
PASS  6. no log files inside the container (LOG_CHANNEL=stderr)
exit=0

$ docker run --rm -v /Users/pedram/Desktop/PROJECT/Gullio/prodmee-platform:/repo --workdir /repo rhysd/actionlint:1.7.12 -color=false && echo actionlint-ok
actionlint-ok
exit=0
```

## Break-reverts

BR1–BR22, every one failing as expected: `P1-03-break-reverts.md` (summary table, verbatim logs).
- BR4 and BR5 first passed. The tests were strengthened in `1041479`, and BR5's check moved to
  Playwright.
- BR15 is the CI proof.
- BR17 and BR18 prove the e2e environment fix.
- BR19–BR22 prove the walk fixes: the menu's styles reach it, it has a surface, it sits above the
  phone drawer, and it stays clear of its trigger.

## Walk fixes (Pedram's first walk, 2026-11-13)

### F5 — the user menu had no surface

- **Symptom (Pedram, dev server):** the account menu's items (email, English, Español, Sign out)
  were drawn with no background over the Home and Team nav items.
- **Reproduced in the production build too,** before any change: an e2e probe opened the menu and
  read the computed styles. The menu element (`.pm-menu`) had background `rgba(0, 0, 0, 0)` and
  z-index `auto`. So it was not a dev-server difference.
- **Cause:** `PmMenu` styled its content with `<style scoped>`. Reka's `DropdownMenuContent` renders
  its own positioning wrapper (`data-reka-popper-content-wrapper`) around the element that receives
  the `pm-menu` class. Vue puts the component's scope attribute (`data-v-…`) on that wrapper, the
  child component's root, and not on the inner element. So `.pm-menu[data-v-…]` matched nothing:
  no background, border, shadow or layer. The items, rendered from `PmMenu`'s own template, kept
  their scoped styles, which is why the text still looked styled.
- **A second defect found by the new check:** on phones the menu opens from the drawer, but
  `--z-dropdown` (1100) was below `--z-drawer` (1200). The menu, teleported to `<body>`, was drawn
  under the drawer. `--z-dropdown` is now 1500, above the drawer and dialogs and below toasts. The
  other layers keep the prototype's values.
- **Fix:** `PmMenu`'s styles are not scoped (with a comment saying why); its class names are unique
  to it. Plus the layer change above.
- **Every overlay checked the same way**, in the dev server and the production build, desktop and
  phone:

| Overlay | Teleported? | How it is styled | Result |
|---|---|---|---|
| `PmMenu` (user menu) | yes, inside Reka's popper wrapper | was scoped (broken); now unscoped | fixed; checked |
| `PmDialog` (invite) | yes; `DialogContent` is itself the element | scoped; the scope attribute lands on it | was fine; checked |
| `PmConfirm` (owner change, disable) | through `PmDialog` | as above | was fine; checked |
| `PmToaster` (toast) | no; fixed position in the app | scoped plain elements | was fine; checked |
| Phone drawer (`AppShell`) | yes; `DialogContent` is the element | scoped | was fine; checked |

  No other Reka popper (popover, tooltip, select) is used.

### F6 — the test gap

- **`expectOverlay(page, overlay, { name, trigger?, covers? })`** in `web/e2e/support.ts` checks
  three things:
  1. **Opaque:** the overlay's computed background has alpha 1.
  2. **On top:** at a 3×3 grid of points inside it (clipped to the viewport), and at the middle of
     its overlap with each `covers` element, `document.elementFromPoint` returns an element inside
     the overlay. Each `covers` element must actually overlap it.
  3. **Clear of its trigger:** its box does not intersect the trigger's box.
- **Where it runs:**
  - the user menu (trigger: the user row; covers: Home), desktop and phone, in `switch-company.spec.ts`;
  - the phone drawer;
  - the invite dialog (covers the main content);
  - the confirm dialog;
  - the toast, in `team.spec.ts`.
- **The suite also runs against the dev server:** `npm run e2e:dev` (`PRODMEE_E2E_WEB=dev` in
  `playwright.config.ts`), and the gate board runs both.
- **Break-reverts:**
  - BR19 brings back the walk's defect;
  - BR20 removes the menu's background;
  - BR21 brings back the old layer;
  - BR22 pulls the menu over its trigger.

  Each fails the new assertion.
- **Screenshots:** a screenshot of each open overlay is in `P1-03-screenshots/`:
  - `*-13-user-menu.png` (new; on phone, the menu over the drawer);
  - `*-05-invite-dialog.png`;
  - `*-06-invited.png` (toast);
  - `*-09-confirm-owner.png`;
  - `phone-*-02-home-sidebar.png` (drawer).

### F7 — why the earlier screenshots and e2e runs did not show it

- **Which build:**
  - Every e2e run and every screenshot used the **production build** (`npm run build && vite
    preview`).
  - Pedram walked the **dev server** (`npm run dev`), which serves CSS differently: `<style>` tags
    injected by JavaScript, not an extracted file.
- **The difference did not matter here.** The defect was identical in both builds (proved above).
- **The real reason is that nothing ever opened the user menu:**
  - no e2e step, screenshot or axe check opened it;
  - the language switch in e2e used the login page's buttons, not the menu;
  - the `PmMenu` Vitest spec runs in jsdom, which applies no component CSS, so it proves roles and
    keyboard behaviour but not appearance;
  - the menu in the dev-only gallery was never opened and looked at.
- **Axe would not catch it either:** it checks contrast, not whether one layer is drawn over
  another.

## CI proof (P12)

| Run | Commit | Result | Durations |
|---|---|---|---|
| Baseline, `scratch/p1-03-e2e-proof-2` | `e25b9f9` (the chunk tip, unchanged) | **all five green** — https://github.com/pedram-kh/prodmee-platform/actions/runs/43326186350 | api 1 m 15 s · contract 1 m 39 s · web 2 m 03 s · image 2 m 32 s · **e2e 2 m 46 s** |
| BR3, the same branch | `63c4fbd` (`--text3` back to #5c6676) | **e2e red** (`color-contrast: p, label, a`), web red (`tokens.spec.ts`), others green — https://github.com/pedram-kh/prodmee-platform/actions/runs/43326671095 | — |
| First baseline, `scratch/p1-03-e2e-proof` | `1041479` | **e2e red**, `503 /api/v1/health` — https://github.com/pedram-kh/prodmee-platform/actions/runs/43303386520 | see below |

Both scratch branches and the temporary local branch are deleted.

## The e2e environment fix

- **What happened.** The first CI baseline (`1041479`) failed in `e2e`. The status page's
  `GET /api/v1/health` answered 503 because storage was failing: the e2e API had no S3 settings.
  - Locally the same suite had passed every time. `web/e2e/env.ts` never set the `AWS_*` values,
    and Laravel filled them in from Pedram's `api/.env`.
  - I stopped and reported (C3).
- **The fix (cleared by Pedram and Claude), in `e25b9f9`:**
  1. **Throwaway values.** `web/e2e/env.ts` sets the throwaway SeaweedFS `AWS_*` values and
     `FILESYSTEM_DISK=s3`. The CI `e2e` job gained the `s3` service, with the same image, env,
     port and health check as the `api` job.
  2. **Structural, not a checklist.** `api/bootstrap/app.php` honours `PRODMEE_ENVIRONMENT_FILE`.
     The e2e API, worker and seed set it to `tests/environment.empty`, the file Pest already uses,
     so local and CI read the same (empty) file.
  3. **Proven on every run.** The first `seed` test, `the e2e API reads no .env file`, asks the app
     for `environmentFilePath()` and fails unless it is the empty file.
  4. **Proven by break-revert.**
     - **BR17:** one `AWS_*` value removed fails locally exactly as CI did (503 health).
     - **BR18:** removing the switch makes the proof test fail with the path of `api/.env`.
  5. **Without opening `api/.env`.** The suite passed with the variable alone pointing Laravel at the
     empty file: I did not open, edit, move or rename `api/.env`.

     Direct check through `php artisan tinker`:
     - with the variable, `environmentFilePath()` is `…/api/tests/environment.empty`;
     - without it, `…/api/.env`.
- **Runner audit (step 3 of the instruction):**

| Runner | Reads `api/.env`? | Action |
|---|---|---|
| `composer test` (Pest) | No: `tests/environment.empty` (since P0-02) | none |
| `npm run e2e` (API, worker, seed) | **Did**; now no | fixed (above) |
| `composer openapi` and `scripts/check-contract.sh` | **Did** (Scramble boots the app); now no | `openapi` script prefixed with `PRODMEE_ENVIRONMENT_FILE=tests/environment.empty`; the regenerated spec is byte-identical |
| `scripts/smoke-web.sh` | No: web only, and no `web/.env*` exists | none |
| `scripts/smoke-image.sh` (and `--keep`) | No: the container gets `-e` values only; check 6 proves there is no `.env` in the image | none |
| Walk commands: `php artisan serve`, `queue:work`, `migrate`, `user:create`, `company:create` | Yes, by design: they are the developer's own environment | none |

- **The trap** is recorded in the resumption notes: "a green local run proves nothing about an
  environment it silently borrowed."

## Review fixes (Claude's workflow review, 2026-11-12), `5e34a0c`

| | Finding | Fix | Proof |
|---|---|---|---|
| F1 | The Team page header did not name the page "Team" | The header and nav read "Team" / "Equipo"; "Members" is only the table caption | e2e heading checks (`team.spec.ts`, `switch-company.spec.ts`) |
| F2 | The phone header was not kept to one row | One row: ☰ level with the title, no wrap, the badge and count hidden, a compact primary action | `expectOneRowHeader` in e2e at 375px, EN and ES (`PRODMEE_E2E_SWAP_LOCALES=1`); `phone-*-04-team.png` |
| F3 | Stacked rows showed an "Actions" label over an empty cell | `PmTable` marks cells with no rendered content `data-empty="true"`, hidden on phones | `PmTable` spec; e2e own row |
| F4 | `PmConfirm` focused ✕ first | `initial-focus` on Cancel (`PmDialog` `initialFocus` prop) | `PmConfirm` spec; e2e; BR16 |

## End to end and screenshots

- 8 tests: seed (2), setup (2), and `switch company` plus `invite, accept in a second browser,
  change a role, disable` on desktop and phone.
- 52 screenshots in `docs/reviews/P1-03-screenshots/`, `{desktop,phone}-{en,es}-NN-*.png` (13 per
  profile, including `13-user-menu` since the walk fixes), taken with `PRODMEE_E2E_SHOTS`. The ES-desktop and EN-phone sets come from the swapped
  run. Six `prototype-*.png` files sit beside them for comparison.

## CI at the chunk tip (after clearance)

`chunk/p1-03-shell` pushed at `f94761c` (`P1-03: walk and clearance`): https://github.com/pedram-kh/prodmee-platform/actions/runs/43335654023, **all five jobs
green**.
- api 1 m 21 s
- contract 1 m 37 s
- web 1 m 39 s
- image 2 m 22 s
- e2e 2 m 50 s

`main` fast-forwards to the chunk tip after a green run at that exact commit (TD-008).

## For Pedram's walk

Setup, once (Docker running; your `api/.env` needs no change):

```bash
cd ~/Desktop/PROJECT/Gullio/prodmee-platform && git switch chunk/p1-03-shell
```

```bash
docker compose up -d --wait
```

```bash
cd ~/Desktop/PROJECT/Gullio/prodmee-platform/api && composer install && php artisan migrate
```

Then three terminals:

```bash
cd ~/Desktop/PROJECT/Gullio/prodmee-platform/api && php artisan serve --port=8010
```

```bash
cd ~/Desktop/PROJECT/Gullio/prodmee-platform/api && php artisan queue:work
```

```bash
cd ~/Desktop/PROJECT/Gullio/prodmee-platform/web && nvm use && npm ci && npm run dev
```

The walk (with the companies you created in the P1-02 walk; a second one makes the switcher show):

| # | Step | Expect |
|---|---|---|
| W1 | Open <http://localhost:5180> signed out | The dark login card with the red top bar, the logo and "One platform · three doors"; sign in with the code from Mailpit (<http://localhost:8030>) |
| W2 | Home | Sidebar: logo, company switcher, your name and role, Home and Team, System status at the foot. No door switcher. Switching company changes the home card |
| W3 | Click your name → Español, then back to English | The whole app changes language; the menu works with arrow keys and Escape |
| W4 | Team → **Invite** (press Escape once, then open it again) and invite any email as Member | Escape closes the dialog and focus returns to Invite; the toast confirms, and the invitation is listed |
| W5 | On a member's row choose **Owner**, then Cancel; choose **Admin**; then **Disable** | Owner asks first and Cancel keeps the role; Admin applies directly; the disable confirmation opens with **Cancel** focused |
| W6 | Dev tools, 375px wide: Team, then ☰ | The header stays on one row; rows stack with labels and no empty "Actions" label on your own row; ☰ opens the drawer, Escape closes it |
| W7 (F5) | Click your name, at desktop width and then at 375px inside the ☰ drawer | The menu opens below your name on its own dark card with a border and shadow, fully covering the nav behind it; nothing shows through. Do the same with the invite dialog, a confirm dialog and a toast |

Optional:
- The gallery at <http://localhost:5180/_gallery>, in development only.
- The status page.
- The whole suite in one command (Docker up; it uses its own ports and database):

```bash
cd ~/Desktop/PROJECT/Gullio/prodmee-platform/web && npm run e2e
```

```bash
cd ~/Desktop/PROJECT/Gullio/prodmee-platform/web && npm run e2e:dev
```

## Deviations and honest limits

1. **The first e2e runs passed locally only because of `api/.env`.** The e2e API filled the missing
   S3 settings from Pedram's file. Nothing local showed it; **the CI baseline run found it**
   (https://github.com/pedram-kh/prodmee-platform/actions/runs/43303386520).
   - Before the fix, every local e2e "pass", including the one on the first S6 board, proved
     nothing about the environment the suite declares.
   - Fixed structurally in `e25b9f9` (above). The trap is in the resumption notes.
2. **`api/bootstrap/app.php` changed**, which the plan did not list. It is the smallest place to
   choose the environment file before Laravel loads it. It does nothing unless
   `PRODMEE_ENVIRONMENT_FILE` is set, and production never sets it.
3. **The jsdom Escape check is not meaningful.** In jsdom the dialog closes on Escape even when
   Reka's escape event is prevented; I did not find which path closes it there.
   - The Playwright check (`team.spec.ts`) carries the claim: BR5 fails there.
   - The jsdom spec is kept only as a smoke check.
4. **BR8's router test does not catch the gallery in the build;** it checks the runtime option. The
   smoke check does catch it, as planned.
5. **Chromium only** (P9, TD-023). Safari and Firefox are not exercised.
6. **The phone header hides the role badge and count** to stay on one row (F2). The sidebar still
   shows the role.
7. **Members are a table, not the prototype's person cards** (D4, plan "What it will look like").
   At phone width the table stacks into labelled rows.
8. **Contrast:** two prototype text colours are lifted (P5). Grey labels are slightly brighter than
   in the prototype.
9. **Nav shows only Home and Team** (P-7, P8). The prototype's other entries are later chunks.
10. **The breakpoint is a literal** `760px` in each media query (T3): CSS cannot use a custom
    property there. Stylelint allows that one value.
11. **The S5 tests live in `api/tests/Feature/Platform/ValidationMessagesTest.php`;**
    `TranslationsTest` (EN/ES parity) stays in `api/tests/Feature/`.
12. **`PmTable` computes empty cells (F3)** by inspecting the slot's output. CSS `:empty` cannot
    work, because Vue's slot fallback leaves an empty text node.
13. **The account language applied on every page was already done in P1-02** (its finding 4), not
    here.
14. **The P1-03 TD-018 entry** moved to `tech-debt-closed.md`, with a closing note.
15. **EP and Crew prototype styles are not inventoried** (TD-024); they arrive with their phases.
16. **The user menu shipped to the walk with no surface (F5),** and on phones it opened under the
    drawer. The gates, the e2e runs and 48 screenshots were all green, because none of them opened
    the menu (F7). Pedram's walk found it, not a test. Fixed, with an assertion that fails on it
    (BR19–BR22).
17. **The dev-server run is local only.** CI's `e2e` job still runs the production build. Adding a
    second CI run would change the workflow, which needs clearance; the gate board runs both.
18. **`expectOverlay` samples points; it does not compare pixels.** A partly transparent child
    inside an opaque overlay, or an overlay drawn over content outside the sampled points, would
    not be caught. The screenshots of each open overlay are there for a human to look at.
19. **Observed, not changed (P1-02 behaviour):**
    - In the dev server, Vue logs "Unhandled error during execution of mounted hook" for
      `MembersPage` when a test navigates away while its first load is still in flight. Nothing is
      shown to the user, and the production build logs nothing.
    - With two companies and none chosen, the switcher shows "—" and Home has no company card until
      one is picked (TD-025, trigger P1-04).

## Deferred (with triggers)

| Item | Where | Trigger |
|---|---|---|
| Firefox and WebKit in the e2e suite | TD-023 | The Staging chunk, or the first engine-specific bug |
| EP and Crew styles | TD-024 | Phases 6 and 7 |
| A "Choose a company" prompt in the switcher | TD-025 | P1-04 |
| Phase-2 building blocks (kanban, filter bar, progress, chips) | inventory I3 | The chunks that use them |

## Deploy-log entry

None: no environment exists, no migration and no new runtime setting. `PRODMEE_ENVIRONMENT_FILE` is
for test runners only, and production never sets it.

## Spot-checks performed

- The F5 cause read from computed styles in the production build, before and after the fix
  (background `rgba(0, 0, 0, 0)` → `rgb(35, 42, 57)`, z-index `auto` → `1100`, then `1500` after the
  layer fix).
- `environmentFilePath()` through tinker, with and without the variable (above).
- The regenerated OpenAPI spec is unchanged after the `composer openapi` fix (`check-contract.sh`).
- `git status` was clean apart from the docs before this commit; no `.env` file is tracked
  (`git ls-files | grep -E '(^|/)\.env$'` is empty).
