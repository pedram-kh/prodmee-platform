# P1-03 App shell and design system — plan

Status: Cleared 2026-11-12 (rulings below) · Author: Claude Code · Mode A (new dependencies, translation
keys, a new CI job, API validation messages, accessibility)
Inventory: `docs/reviews/P1-03-inventory.md`

## What we are building and why

- **What it does:** after this chunk, Prodmee looks like the vJul23 prototype instead of plain
  placeholder pages.
  - **The frame:** a dark interface with the red accent, a sidebar with the Prodmee logo, your
    company, your name and the navigation, and a header on each page with its title and actions.
    On a phone the sidebar folds into a menu button.
  - **The pages:** login, home, team members (invite, change role, disable, pending invitations),
    accepting an invitation, the system status page and the "not in a company yet" state are
    restyled. Everything behaves exactly as today.
  - **Doors:** the sidebar only shows doors you have. Today that is Slate alone, so no door
    switcher appears; Content and Crew show up when those personas exist (phases 4 and 7).
  - **Errors in Spanish:** the API's per-field validation messages now follow your language
    (closes TD-018).
  - **Automated walk:** the flows you walked by hand in P1-02 run on every push. The suite signs
    in with an emailed code, invites someone and accepts as them in a second browser, switches
    company, changes a role and disables a member, at desktop and phone width.
- **How it works:**
  - **One file of design tokens:** colours, type sizes, spacing, radii, shadows, breakpoints and
    layers, as CSS variables.
  - **A small set of building blocks** (button, field, table, dialog, menu, and so on) that use
    only those tokens. A lint rule rejects a raw colour or pixel value anywhere else, so the look
    stays consistent and can be changed in one place.
  - **Fonts are self-hosted:** Inter and JetBrains Mono, as in the prototype. Nothing loads from
    another website, so the strict security policy stays as it is.
  - **Accessibility is built in and checked automatically:** keyboard focus that you can see,
    labels on every field, dialogs that keep focus inside and close with Escape, menus and tabs
    that work with the keyboard, and colours that meet the WCAG AA contrast standard.
  - **A component gallery page** shows every building block for review in development only. A
    test proves it is not in the real build.
- **Why this way:**
  - **Tokens and a few components, not a big UI framework.** The prototype's look is simple and
    consistent. A framework such as Vuetify or PrimeVue would bring its own look to fight, a large
    bundle, and often inline styles our security policy blocks.
  - **A small "headless" accessibility library (Reka UI, P2)** for the three components that are
    hard to make keyboard- and screen-reader-correct by hand: dialog, dropdown menu and tabs. Its
    unstyled parts are dressed in our tokens. The alternative, writing them ourselves, is possible
    but easy to get subtly wrong.
  - **Playwright end-to-end tests** replace the throwaway scripts used in P1-01 and P1-02. They are
    committed, run in CI, and fail on any security-policy violation or accessibility error.
- **What it does not do yet:**
  - No new features or endpoints.
  - No profiles (P1-04), notifications (P1-05), Sícala (P1-06) or admin screens (P1-07).
  - No per-company branding and no light theme: the prototype has none.
  - Phase 2 building blocks (kanban board, filter bar, progress bars, chips) arrive with the chunks
    that use them (inventory I3).
- **Risk:**
  - PROD-DATA RISK: NONE (line below).
  - New dependencies for clearance (listed below).
  - The prototype's grey label text and red text fail the AA contrast standard. I propose slightly
    lighter shades (P5), so labels will look a touch brighter than in the prototype.
  - The new CI job adds about 5 minutes, run in parallel with the others.

PROD-DATA RISK: NONE — web app, tests and API validation message files only; no schema change, no
migration, no data command; no environment exists.

## Locked decisions (copied from the kickoff)

- **D1:** branch `chunk/p1-03-shell`; nothing pushed until cleared.
- **D2:** the visual target is the vJul23 prototype. Where it differs from the old platform's
  `style.css`, the prototype wins; the old stylesheet only fills gaps. Every resolved difference is
  listed (inventory I2, and "What it will look like" below).
- **D3:** design tokens live in **one** file as CSS custom properties: colours, type scale, spacing,
  radii, shadows, breakpoints, z-index.
  - Components use tokens only: no raw colour or pixel values, enforced by a lint rule.
  - The fonts are self-hosted; nothing loads from another origin, and the CSP stays strict.
- **D4:** base components live in `web/src/shared/design-system/`, each with a Vitest test:
  - button, text input, select, checkbox, form field (label and error), table, tabs, modal/dialog;
  - dropdown menu, toast/notice, card, badge, avatar, empty state, spinner/skeleton, page header.
  - A headless library, an icon set and the way styles are written are plan questions.
- **D5:** the app shell lives in `web/src/shared/layout/`.
  - Sidebar navigation; a top bar with the company switcher and the user menu (name, language,
    sign out).
  - A door switcher that shows **only** the doors the user has.
  - No controls for features that are not built.
- **D6:** restyle login, home, members, accept invitation, status and the "not in a company yet"
  state with the components. No behaviour changes; tests keep passing or are updated only for
  markup.
- **D7:** responsive (375px) and accessible.
  - Labels on inputs; visible focus.
  - Modals trap focus and close on Escape; menus and tabs work by keyboard.
  - WCAG AA contrast.
  - An automated accessibility check runs in tests.
- **D8:** a component gallery, available in development only and absent from the production build;
  a test proves it is absent.
- **D9:** API validation `fields` messages follow Accept-Language in EN and ES, closing TD-018.
- **D10:** committed Playwright end-to-end tests: sign in by code; invite and accept in a second
  browser context; switch company; change a role; disable a member.
  - Run locally with one command, and in a new CI job against the local stack services.
  - Desktop and phone width.
- **D11:** out of scope: new features or endpoints, profiles, notifications, Sícala, per-company
  branding, theme switching (the prototype has none).

## Dependencies (for clearance)

| Package | Kind | Version | Licence | Why |
|---|---|---|---|---|
| `reka-ui` | runtime | 2.11.x | MIT | Headless, accessible Dialog, DropdownMenu and Tabs (P2). Unstyled, tree-shaken. Only its Splitter injects `<style>`, and we don't use it (inventory I4) |
| `@lucide/vue` | runtime | 1.72.x | ISC | Icons as SVG components, same stroke style as the prototype's SVGs (P3) |
| `@fontsource-variable/inter` | runtime (font files) | 5.3.x | OFL-1.1 | Self-hosted Inter |
| `@fontsource-variable/jetbrains-mono` | runtime (font files) | 5.3.x | OFL-1.1 | Self-hosted JetBrains Mono |
| `stylelint`, `stylelint-config-recommended-vue`, `postcss-html`, `stylelint-declaration-strict-value` | dev | 18.x, 2.x, 2.x, 1.13.x | MIT | The token-only rule (D3, P4) |
| `axe-core` | dev | 4.14.x | MPL-2.0 | Accessibility check in Vitest |
| `@playwright/test`, `@axe-core/playwright` | dev | 1.65.x, 4.14.x | Apache-2.0, MPL-2.0 | End-to-end tests with accessibility checks (D10) |

- **No API dependencies and no new environment variable** in the application.
- `vite.config.ts` reads one optional build-tool variable, `PRODMEE_API_PROXY` (the dev and preview
  proxy target, default `http://127.0.0.1:8010`), so the e2e run can use its own ports (P11).
- The e2e run creates a `prodmee_e2e` database through `migrate --force` (inventory I5).

## What it will look like

The prototype, rendered from `docs/reference/…vJul23l.html` (more in
`docs/reviews/P1-03-screenshots/`):

| Prototype | What will match | What will differ |
|---|---|---|
| ![Team page](P1-03-screenshots/prototype-desktop-team.png) **Team page, desktop** | The 248px sidebar on the surface colour, the logo head, the company select, the user row with initials avatar, mono section labels, nav items with the red-glow active state; the 58px page header with title, role pill and actions; card colours, borders, 6px radius, Inter and JetBrains Mono | The nav shows only **Home** and **Team** (P-7, P8). No Sícala card or orb. No "Viewing as" select. No door-switch buttons while you have one door. Members shown as a **table** with role and status controls (D4), not person cards. Mono labels a little brighter (P5). The company switcher and user menu sit where P1 decides |
| ![Slate board](P1-03-screenshots/prototype-desktop-slate-board.png) **Slate board, desktop** | The shell and header pattern (title, role pill, count chip, primary red button on the right) | The board itself is phase 2; nothing of it appears now |
| ![Phone menu](P1-03-screenshots/prototype-phone-menu.png) **Phone, menu open** | Below 760px: a ☰ button, the sidebar as a drawer (84% wide, max 300px) over a dark backdrop | The drawer traps focus and closes with Escape or the backdrop. Tables become stacked labelled rows (the old platform's pattern, filling a gap). Inputs use 16px text so iOS does not zoom |
| ![Door gate](P1-03-screenshots/prototype-desktop-start.png) **Door gate** | The login page borrows this centred brand look: logo, mono tagline. The card itself is the EP app's login box: card colour, 3px red top bar (inventory P-5) | No door picker: you go straight to Slate, the only door you have |

## The shell (P1)

```
Desktop (≥ 761px)                                     Phone (≤ 760px)
┌─ sidebar 248px ───────────┬─ page header 58px ───────────────┐  ┌ ☰ ─ page header ─────────┐
│ [Prodmee logo]            │ Team  ROLE PILL      [+ Invite]  │  │ Team         [+ Invite]  │
│ Company: [Acme Films ▾]   ├──────────────────────────────────┤  ├──────────────────────────┤
│ (GD) Ana García  ›  ──────┼─▶ user menu: language,           │  │ content                  │
│      Owner                │    sign out                      │  │                          │
│ VIEW                      │ content (24px padding)           │  │ ☰ opens the sidebar as a │
│  ⌂ Home                   │                                  │  │ drawer (focus trapped,   │
│  ◐ Team                   │                                  │  │ Esc / backdrop closes)   │
│ (door switch: only with   │                                  │  │                          │
│  two or more doors)       │                                  │  │                          │
│ System status · v…  (mono)│                                  │  │                          │
└───────────────────────────┴──────────────────────────────────┘  └──────────────────────────┘
```

## Sub-steps (each one ends green on its own)

### S1 — Tokens, fonts, logo, lint rules, accessibility helpers

- `web/src/shared/design-system/tokens.css`: **the one token file** (D3).
  - **Colours:**
    - the prototype set (inventory I1);
    - `--text3` and a `--red-text` for AA (P5);
    - semantic `--ok` / `--info` / `--warn` / `--danger` with glow variants (the prototype's
      hard-coded hues: ok #4dcc88, info #5599dd, warn #d98a44, danger #e0524f, each checked for
      AA when used as text).
  - **Type scale:**
    - `--fs-label` 9px mono, `--fs-xs` 11, `--fs-sm` 12, `--fs-md` 13, `--fs-input` 14 (16 on
      phones), `--fs-lg` 16, `--fs-xl` 20, `--fs-2xl` 22;
    - weights; letter-spacings for mono labels; two font stacks.
  - **Other scales:**
    - spacing `--sp-1`…`--sp-8` (4, 6, 8, 11, 14, 18, 24, 30px: the recurring prototype values);
    - radii (`--r` 6, `--r-sm` 4, `--r-md` 8, `--r-lg` 10, `--r-pill` 999px, `--r-round` 50%);
    - shadows (popover, toast, menu);
    - z-index ladder (inventory I1: dropdown 1100, drawer backdrop 1150, drawer 1200, menu button
      1300, dialog 1400, toast 2000);
    - motion `--t-fast` .15s / `--t` .2s;
    - layout `--sidebar-w` 248px, `--topbar-h` 58px;
    - a focus ring `--focus` (2px red-tinted outline).
  - **Breakpoints** are tokens too. CSS cannot use variables in `@media`, so the token file also
    exports the 760px phone breakpoint as a custom media value, read by a tiny PostCSS step.
    Fallback: the one breakpoint is written once as `@media (max-width: 760px)` in an allowlisted
    file; this is open item T3.
- `base.css`: reset, body, the self-hosted `@font-face` imports, `:focus-visible` ring,
  `::selection`, `.mono`, a visually-hidden utility, and `prefers-reduced-motion`.
- Logo: the prototype's mark (line 1341, base64 PNG) extracted once into
  `web/src/assets/prodmee-mark.png` (P14).
- **Enforcement:**
  - **Stylelint** (`npm run lint` runs ESLint, then Stylelint) with
    `stylelint-declaration-strict-value`. In `.vue` and `.css` files other than `tokens.css`,
    colour, background, border colour, fill, stroke, box-shadow, font-size, font-family, radius,
    z-index, gap, margin and padding values must be `var(--…)`, `0`, `auto`, `inherit` or
    `currentColor`. No hex, `rgb()`, named colours or raw `px`.
  - **ESLint** `vue/no-static-inline-styles` (P-4).
  - **A Vitest token test:**
    - every token the components use exists;
    - every text/background pair the design uses meets 4.5:1 (or 3:1 for large text, borders and
      focus), computed with the WCAG formula.
- **Accessibility helper:** `src/test/axe.ts` runs `axe-core` on a mounted component and fails on
  any violation. Colour contrast is checked by the token test and in Playwright, because jsdom
  cannot compute it.
- **Green when:** lint (ESLint and Stylelint), typecheck and Vitest pass. The existing pages are
  untouched so far, and Stylelint ignores their old `<style>` blocks until S4 via a temporary list
  that S4 empties.

### S2 — Base components and the gallery (D4, D8)

- In `web/src/shared/design-system/`, one file each, with typed props, tokens only and a Vitest
  spec (rendering, behaviour, keyboard, axe):

| Component | Notes |
|---|---|
| `PmButton` | Variants primary (red), secondary (outline), ghost, danger; sizes md and sm; icon-only with a required `label` (aria-label); `loading` shows a spinner and sets `aria-busy`; renders `<button>` or `<RouterLink>` |
| `PmInput` | `<input>` styled like `.f input`; types text, email, search, number |
| `PmTextarea` | P6 (cheap now, needed by P1-04) |
| `PmSelect` | Native `<select>` (best on phones and for screen readers), styled |
| `PmCheckbox` | Native checkbox with `accent-color` red and a label |
| `PmField` | Label (mono 9px uppercase), control slot, hint, error. Wires `id`, `for`, `aria-describedby` and `aria-invalid` |
| `PmTable` | Real `<table>` with caption (visually hidden allowed), column headers with `scope`; stacked labelled rows ≤760px (`data-label`) |
| `PmTabs` | Reka Tabs (`role=tablist`, arrow keys, Home/End), styled as the prototype's pill row |
| `PmDialog` | Reka Dialog: focus trapped, Escape and scrim close, focus returns to the opener, `aria-labelledby`. Prototype look: card, radius 10, 3px red top bar, head/body/foot; full-screen sheet ≤760px. Includes a `PmConfirm` wrapper (title, text, confirm and cancel) to replace `window.confirm` (P7) |
| `PmMenu` | Reka DropdownMenu: trigger button, items with arrow-key navigation, Escape closes, typeahead; styled like `.pop` |
| `PmToast` + `useToast()` | Bottom-centre stack in an `aria-live="polite"` region; tones ok, info and error; auto-dismiss 5s, paused on hover and focus; a dismiss button |
| `PmNotice` | Inline banner (`.banner` red-glow / green / info), `role="status"` or `role="alert"` by tone |
| `PmCard` | Surface with optional header and footer slots |
| `PmBadge` | Mono pill with tones (neutral, red, ok, info, warn) and an optional dot; role pills use it |
| `PmAvatar` | Initials circle (internal red / external neutral), `aria-hidden` when next to the name |
| `PmEmptyState` | Glyph or icon, title, text, optional action slot |
| `PmSpinner`, `PmSkeleton` | Spinner with an accessible label (`role="status"`); skeleton blocks honouring `prefers-reduced-motion` |
| `PmPageHeader` | Title (h1), optional badge, count, actions slot; renders into the shell's header bar |
| `PmIcon` | Thin wrapper over Lucide icons: size by token, `aria-hidden` unless labelled |

- **Gallery** at `/_gallery`, registered only when `import.meta.env.DEV` (a dynamic import inside
  the guard, so the build drops it). It shows every component in every variant, in English and
  Spanish.
  - **Proof:** `scripts/smoke-web.sh` asserts the built `dist/` contains no gallery chunk and no
    gallery marker string.
  - A Vitest router test asserts that the production route table has no `/_gallery`.
- **Green when:** every component spec passes (including axe), and so do lint, typecheck,
  `i18n:check` and `smoke-web.sh`.

### S3 — The app shell (D5, D7)

- `web/src/shared/layout/`:
  - `AppShell.vue`: sidebar, header bar and `<main id="content">`, plus a "skip to content" link as
    the first focusable element.
  - `AppSidebar.vue`: logo, company switcher, user row and menu, nav, door switch, footer.
  - `AppHeader.vue`: the page header bar; pages fill it through `PmPageHeader`.
  - `CompanySwitcher.vue`: restyled from P1-02 (same store).
  - `UserMenu.vue`: `PmMenu` with name and email, language (English, Español), "Sign out".
  - `DoorSwitcher.vue`: renders **nothing** when the user has fewer than two doors. Today
    `doors = ['slate']` for anyone with an active membership, and `[]` without one.
  - `useDoors()`: computes the doors from personas. Today only memberships exist; the writer and
    crew personas plug in at phases 4 and 7.
  - `NavMenu.vue`: Home, and Team for owners, admins and members (P8). The same rule decides the
    route guard.
- **Placement** follows P1 (recommended: the prototype's sidebar for the switcher and user row, and
  the header for page title and actions).
- **Phone (≤760px):** a ☰ button (`aria-expanded`, `aria-controls`) opens the sidebar as a modal
  drawer.
  - Focus is trapped, Escape and the backdrop close it, focus returns to ☰, and the body does not
    scroll behind it.
  - Following a nav link closes the drawer.
- **Routes:** the signed-in pages render inside `AppShell` (a layout route). Login, accept
  invitation and status stay outside it, as full-page layouts.
- **Green when:** shell specs pass:
  - the door switcher hidden with one door and shown with two;
  - only built features in the nav;
  - the drawer's keyboard behaviour;
  - the user menu's keyboard behaviour;
  - the skip link;
  - axe on the shell.

  Existing page specs pass with markup-only updates.

### S4 — Restyle the pages (D6)

- **Login:** a centred card (3px red top bar, logo, mono tagline), with the email and code steps
  in `PmField` / `PmInput` / `PmButton` and the language switch below. Same flow, same messages.
- **Home:** page header "Home"; greeting card; the no-company state as `PmEmptyState`; lost-access
  `PmNotice`. The company switcher moves into the shell.
- **Team (members):**
  - Page header "Team" with role badge and an **Invite** button.
  - Members in `PmTable`: name, email, role (`PmSelect`, or a badge when not editable), status
    badge, actions (`PmButton` sm: disable, enable).
  - Pending invitations in a second `PmTable` (with the "inviter no longer allowed" `PmNotice`
    and resend and revoke).
  - Invite form in a `PmDialog` opened from the header (P7). Disable confirmation in `PmConfirm`
    (P7).
  - Toasts for "Invitation sent" and errors.
  - The same API calls, the same rules, the same messages.
- **Accept invitation:** the login-card layout, the same states.
- **Status:** a card with check rows and `PmBadge` (ok / failing), the same polling and retry.
- **Every old `<style>` block is replaced by token-only styles.** The S1 Stylelint ignore list
  becomes empty.
- **Green when:** all page specs pass (updated for markup only, P7 aside), and so do axe on each
  page, lint, typecheck, `i18n:check` and Prettier.

### S5 — API validation messages in EN and ES (D9)

- `api/lang/en/validation.php`: Laravel's English messages for the rules in use (published with
  `php artisan lang:publish`, trimmed to what we use, or kept whole).
- `api/lang/es/validation.php`: a Spanish translation of the same keys, plus `attributes` for every
  request field in use, so "The email field is required" reads "El campo correo electrónico es
  obligatorio". Request fields: email, code, name, locale, role, defaultLocale, defaultCurrency,
  token, cursor and limit.
- `TranslationsTest` keeps the files at parity. TD-018 closes into `tech-debt-closed.md`.
- **Tests:**
  - `validation field messages follow Accept-Language` (en and es, for login-code,
    PATCH /me and the invitation create);
  - `every rule used by a form request has an English and a Spanish message`, a test that walks
    the rules of every FormRequest.
- **Green when:** the API suite, Larastan and Pint pass, and `OpenApiTest` is unchanged (messages
  are not in the spec).

### S6 — Playwright end-to-end tests and the CI job (D10)

- `web/e2e/`, Playwright with `@axe-core/playwright` (inventory I5).
  - `playwright.config.ts` defines the projects:
    - `setup` signs Ana in by code and saves her storage;
    - `desktop` is Chromium at 1280×800;
    - `phone` is Chromium at 375×812 with touch, in Spanish (P10).

    `workers: 1`, `retries: 0`, traces on failure.
  - `globalSetup` does three things:
    - migrates `prodmee_e2e` fresh;
    - seeds through `user:create` and `company:create` (Acme and Beta for Ana);
    - writes the run's emails to a fixture file.
  - `webServer` starts the API (`php -S`), `queue:work` and `npm run build && vite preview` (the
    production build with the CSP) on e2e ports.
  - **Fixtures:**
    - `mailpit.ts`: latest code, invitation link;
    - `guard.ts`: fails on any console error or `securitypolicyviolation`, and runs an axe check
      after each navigation.
- **Specs:**
  - `auth.setup.ts`: sign in by code (the D10 "sign in by code" test).
  - `team.spec.ts`:
    - invite as Member, then accept in a **second browser context** as the invitee (signed in
      by code through the accept link);
    - the token leaves the address bar, and the invitee lands in the company;
    - change the invitee's role to Admin;
    - disable them: the invitee's page shows "no longer have access" on the next navigation.
  - `switch-company.spec.ts`:
    - the switcher lists Acme and Beta;
    - switching changes the Team page's company;
    - X-Company follows.
- **One command locally:** `cd web && npm run e2e`, which needs `docker compose up -d --wait`.
- **CI:** a new job `e2e` in `.github/workflows/ci.yml`.
  - Service containers postgres, redis and **mailpit**.
  - PHP and Node set up as in the other jobs, then `npx playwright install --with-deps chromium`
    (cached).
  - `npm run e2e`.
  - The report and traces are uploaded on failure.
  - Actions pinned by SHA (repo setting).
- **Green when:** `npm run e2e` passes locally three times in a row, and `actionlint` passes.

### S7 — Docs

- **`02-CONVENTIONS.md`:** the design-system rules: tokens only, the `Pm*` components, icons, no
  static inline styles, dynamic values via custom properties.
- **`07-TESTING.md`:** the Playwright layer as built, the a11y checks, and how to run them.
- **`CLAUDE.md` §7:** `npm run e2e`.
- **`05-SECURITY.md`:** self-hosted fonts; the CSP unchanged.
- **Tech debt:** TD-018 closed; new rows (open items T5, T6).
- **Review package:** the review, the break-reverts, screenshots of every page, desktop and phone,
  EN and ES (taken by Playwright), the change log, and resumption Part 2.

## Tests (by name)

**Tokens and lint** (`src/shared/design-system/tokens.spec.ts`, Stylelint, ESLint):
1. `every colour pair used for text meets WCAG AA` (computed; the pairs are listed in the spec)
2. `every var(--…) used in components is defined in tokens.css`
3. Stylelint: `a raw colour or px value outside tokens.css fails` (proved by BR1, BR2)
4. ESLint: `a static inline style in a template fails` (BR10)

**Components** (one spec each; every spec ends with an axe check):
5. `PmButton renders variants, is disabled and busy while loading, icon-only needs a label`
6. `PmField connects label, hint and error to the control` (`for`/`id`, `aria-describedby`,
   `aria-invalid`)
7. `PmInput, PmTextarea, PmSelect and PmCheckbox emit v-model updates`
8. `PmTable renders headers with scope and labels each cell for the stacked layout`
9. `PmTabs moves with arrow keys, Home and End, and shows the selected panel`
10. `PmDialog traps focus, closes on Escape and on the scrim, and returns focus to the opener`
11. `PmConfirm resolves true on confirm and false on cancel or Escape`
12. `PmMenu opens from the keyboard, arrow keys move, Enter selects, Escape closes`
13. `PmToast announces in a polite live region and dismisses`
14. `PmNotice uses status or alert by tone`
15. `PmCard, PmBadge, PmAvatar, PmEmptyState, PmSpinner, PmSkeleton and PmPageHeader render their
    slots and labels`

**Shell** (`src/shared/layout/*.spec.ts`):
16. `the door switcher renders nothing with one door and lists the doors with two`
17. `the nav shows only Home and Team, and hides Team from an external`
18. `the user menu shows the name and switches language and signs out from the keyboard`
19. `the phone drawer opens from the menu button, traps focus, closes on Escape and on navigation`
20. `the skip link moves focus to the main content`
21. `the gallery route does not exist in production` (router built with `DEV=false`)

**Pages** (existing specs, updated for markup only, plus):
22. `login, home, team, accept and status pass an axe check`
23. `the team page invites from a dialog and confirms disabling in a dialog` (P7)

**API** (`tests/Feature/ValidationMessagesTest.php`):
24. `validation field messages follow Accept-Language in English and Spanish`
25. `every rule used by a form request has an English and a Spanish message`

**Web smoke** (`scripts/smoke-web.sh`):
26. `the production build contains no gallery code` (and no `fonts.googleapis`/remote URL in
    `dist`)

**End to end** (Playwright, desktop and phone):
27. `sign in by code` (setup)
28. `invite a member and accept as them in a second browser`
29. `switch company`
30. `change a role`
31. `disable a member and their next page loses the company`
32. On every page in 27–31: `no console error, no CSP violation, no axe violation`

## Break-reverts

| # | Mutation | Expected failure |
|---|---|---|
| BR1 | A hex colour in a component's `<style>` | Stylelint (3) |
| BR2 | A raw `px` padding in a component | Stylelint (3) |
| BR3 | `--text3` back to the prototype's #5c6676 | 1, and the axe contrast check in Playwright (32) |
| BR4 | `PmDialog` without its focus trap (Reka `trapFocus` off) | 10 |
| BR5 | `PmDialog` ignores Escape | 10 |
| BR6 | `PmMenu` rebuilt as a plain `div` list (no menu roles or keys) | 12, 18 |
| BR7 | `DoorSwitcher` shown with one door | 16 |
| BR8 | The gallery route without its `DEV` guard | 21, 26 |
| BR9 | A Google Fonts `@import` in `base.css` | 26, and 32 (a CSP violation in Playwright) |
| BR10 | A static `style="color:red"` in a template | 4 |
| BR11 | `PmField` without `for`/`id` | 6, 22 (axe: label) |
| BR12 | A key removed from `lang/es/validation.php` | `TranslationsTest`, 25 |
| BR13 | `SetLocaleFromRequest` removed from the API middleware | 24 |
| BR14 | Playwright: the invitee signs in under a different email (the accept must refuse) | 28 |
| BR15 | CI (P12): a scratch branch with BR3 applied | the `e2e` job goes red (run URL recorded) |

## Translation keys

**Web (`src/i18n/en.json`, `es.json`)**, in addition to the existing keys, which stay (the
`members.*` texts are reused). Values for **en | es**:

| Key | en | es |
|---|---|---|
| `shell.skipToContent` | Skip to content | Saltar al contenido |
| `shell.openMenu` / `closeMenu` | Open menu / Close menu | Abrir menú / Cerrar menú |
| `shell.nav.label` | Main navigation | Navegación principal |
| `shell.nav.section` | View | Vista |
| `shell.nav.home` / `team` | Home / Team | Inicio / Equipo |
| `shell.doors.label` | Doors | Puertas |
| `shell.doors.switchTo` | Switch to {door} | Cambiar a {door} |
| `shell.doors.slate` / `content` / `crew` | Slate / Content / Crew | Slate / Content / Crew |
| `shell.footer.status` | System status | Estado del sistema |
| `userMenu.label` | Account menu | Menú de la cuenta |
| `userMenu.language` | Language | Idioma |
| `userMenu.signOut` | Sign out | Cerrar sesión |
| `ui.close` | Close | Cerrar |
| `ui.cancel` | Cancel | Cancelar |
| `ui.confirm` | Confirm | Confirmar |
| `ui.loading` | Loading… | Cargando… |
| `ui.dismiss` | Dismiss | Descartar |
| `ui.required` | Required | Obligatorio |
| `home.title` | Home | Inicio |
| `members.invite.open` | Invite | Invitar |
| `members.actions.confirmDisableTitle` | Disable {name}? | ¿Desactivar a {name}? |
| `login.tagline` | Producer platform | Plataforma para productoras |

- The gallery is a development tool and is not translated (P13).
- All component props that carry text take translated strings from the caller; components hold no
  copy of their own except `ui.*`.

**API:** `lang/en/validation.php` and `lang/es/validation.php`: the messages for the rules in use
(`required`, `string`, `email`, `max`, `min`, `in`, `integer`, `uuid`, `prohibited`, `sometimes`
has none) and `attributes` for every field (S5).

## Plan questions

**P1 — Where the company switcher and the user menu live (inventory P-1).**
- A) **The prototype's placement.**
  - The company switcher and the user row (avatar, name, role in the company) sit in the sidebar;
    the user row opens the user menu (language, sign out).
  - The 58px header bar is the page header (title, role badge, actions).
  - On phones, everything is in the drawer.
- B) D5 literally: the top bar holds the company switcher and a user-menu button; the sidebar holds
  logo and nav only.
- **Recommendation: A.**
  - D2 makes the prototype the visual target, and the prototype is consistent: identity and
    context on the left, the page's own title and actions on top.
  - D5's intent (the switcher and user menu always visible) is met either way.
  - B would crowd the header that the phase-2 pages need for their actions.

**P2 — Headless accessibility library.**
- A) **Reka UI** for Dialog, DropdownMenu and Tabs only. Unstyled, tree-shaken, MIT. It handles
  focus trapping, Escape, focus return, roving focus and typeahead.
- B) Hand-written with the native `<dialog>` element plus our own roving-focus code for menu and
  tabs. No dependency.
- C) A styled framework (PrimeVue, Vuetify).
- **Recommendation: A.**
  - The keyboard and screen-reader details of menus and dialogs are where hand-written code fails
    quietly.
  - Reka is the maintained Vue port of Radix.
  - C brings its own look, a large bundle and runtime styles, against D3 and the CSP.
  - Native `<select>` and checkbox stay native.

**P3 — Icons.**
- A) **`@lucide/vue`**: SVG components (24×24 stroke, `currentColor`), the same style as the
  prototype's inline SVGs, imported per icon (tree-shaken).
- B) The prototype's Unicode glyphs (◉ ◐ ▦ …).
- C) Hand-copied SVGs in our own component.
- **Recommendation: A.**
  - Glyphs render differently per font and platform, and screen readers read them out.
  - Lucide matches the prototype's stroke icons and needs no maintenance.
  - The nav keeps the prototype's *shapes* where Lucide has an equivalent.

**P4 — How styles are written and how "tokens only" is enforced.**
- A) **Plain CSS:**
  - `tokens.css` and `base.css`, plus scoped `<style>` in each component;
  - enforced by Stylelint with `stylelint-declaration-strict-value`, run by `npm run lint`;
  - `vue/no-static-inline-styles` in ESLint.
- B) The same CSS, enforced by a custom Vitest test that scans `.vue` and `.css` for hex, `rgb()`
  and `px`. No new tooling.
- C) Tailwind with a token config.
- **Recommendation: A.** Stylelint parses CSS properly (comments, `calc()`, shorthand); a regex test
  does not. C adds a build layer and utility-class markup unlike the prototype's.

**P5 — Contrast (inventory P-2).**
- A) **Keep the prototype's palette, but lift the two failing text colours:**
  - `--text3` #5c6676 → **#8a919e** (≥4.53:1 on every surface);
  - a `--red-text` **#de706c** for red text such as mono section labels and prices;
  - `--red` itself stays #d23b35 for buttons, fills, borders and focus (white on red is 4.75:1).
- B) The prototype's exact values, with an exception recorded for small grey labels.
- **Recommendation: A.**
  - D7 requires AA.
  - The change is a slight brightening of secondary labels, visible side by side but within the
    prototype's look.
  - B would make the automated check (D7) fail or need a hole.

**P6 — Components beyond D4.**
- A) **Add `PmTextarea` and `PmIcon` now** (both small; P1-04 needs the textarea). Defer the rest
  in inventory I3 (kanban, filter bar, chips, progress, stepper, stat tile, toggle, file drop) to
  the chunks that first use them.
- B) Build the phase-2 set now too.
- **Recommendation: A** ("build for active"). The tokens make the later components quick, and each
  will arrive with a screen that proves it.

**P7 — Members page interactions.**
- A) **The prototype's pattern:**
  - an **Invite** button in the page header opens the invite form in a dialog;
  - disabling a member asks in a `PmConfirm` dialog instead of the browser's `window.confirm`;
  - the same API calls and rules, and the e2e covers it.
- B) Keep the inline invite form and `window.confirm`, only restyled.
- **Recommendation: A.**
  - It matches the prototype (header actions open modals, inventory I1).
  - `window.confirm` cannot be styled, translated in its button labels, or tested like the rest.
  - The flow and its outcomes do not change, only where the form appears (a markup change under
    D6).

**P8 — The members page's name in the nav and header.**
- A) **"Team" / "Equipo"**, as in the prototype; the route stays `/members`.
- B) Keep "Members" / "Miembros".
- **Recommendation: A** (D2). The page keeps its "Members" table heading, where the word is
  precise.

**P9 — Browsers for the end-to-end suite.**
- A) **Chromium only**, desktop and phone viewports. Record an honest limit; add WebKit when the
  Staging chunk tests real devices.
- B) Chromium and WebKit (Safari engine): about +2 minutes per run and a larger CI cache.
- **Recommendation: A.** The suite's value is in the flows and the CSP and axe checks, which are
  engine-independent. WebKit is cheap to add later.

**P10 — Language coverage in the end-to-end suite.**
- A) **The desktop project runs in English and the phone project in Spanish.** Every flow is then
  checked once in each language without doubling the runtime.
- B) Both projects in English; Spanish only in Vitest.
- **Recommendation: A.**

**P11 — E2E ports and database.**
- A) **Dedicated:**
  - API 8019 and web 5189, so a running dev stack on 8010/5180 is untouched;
  - the preview proxy target read from `PRODMEE_API_PROXY` (default unchanged);
  - a `prodmee_e2e` database created by `migrate --force` and refreshed every run.
- B) Reuse 8010/5180 and `prodmee_smoke`.
- **Recommendation: A.** Running the suite never interferes with your own walk, or with the image
  smoke test's database.

**P12 — Proving the new CI job can fail.**
- A) After clearance, **push a scratch branch** with BR3 applied, record the red `e2e` run URL in
  the break-reverts, then delete the branch. This is the pattern from P0-02 and P0-03 (07-TESTING:
  "Break-reverts for CI gates are proven with real runs on a scratch branch").
- B) Local break-reverts only.
- **Recommendation: A.** It needs your explicit go, because it is a push.

**P13 — The gallery's language.**
- A) **English only, not translated.** It is a development tool, absent from production (D8).
- B) Translated like any page.
- **Recommendation: A.** It shows each component with both locales' sample text where the component
  carries copy, so Spanish layout is still reviewable.

**P14 — The logo.**
- A) **Extract the prototype's mark** (line 1341, a PNG) into `web/src/assets/prodmee-mark.png` and
  use it in the sidebar head and on the login card.
- B) A text wordmark "Prodmee" in Inter 800 until you supply an official SVG.
- **Recommendation: A, if that mark is the brand you want.** An SVG from you can replace it later
  with no code change.

**P15 — Server field errors under form fields.**
- A) **Not in this chunk.** Pages keep showing their own message per error code (D6, no behaviour
  change). `PmField` supports an `error` prop, and D9 makes the server's field messages ready for
  when a page uses them.
- B) Show the server's (now localised) `fields` messages under each field on the invite and login
  forms.
- **Recommendation: A.** B is a behaviour change better made with the forms of P1-04.

## Open items I am tracking but not asking about

- **T1:** components are named `Pm*` (Prodmee) to avoid clashing with HTML elements and Reka's
  names.
- **T2:** dynamic colours (future stage dots, progress widths) are passed as CSS custom properties
  through `:style`, which the CSP allows (CSSOM). `vue/no-static-inline-styles` stops static ones.
- **T3:** the 760px breakpoint is defined in `tokens.css` as a custom media query and expanded at
  build by a PostCSS custom-media step (Vite's PostCSS, `postcss-custom-media` if needed). If that
  adds a dependency I will instead keep the literal `760px` in one allowlisted mixin file and say
  so.
- **T4:** fonts are imported from the `@fontsource-variable` packages' CSS. Vite copies the woff2
  files into `dist/assets` and rewrites URLs, so the files are same-origin. `smoke-web.sh` asserts
  no remote URL appears in `dist`.
- **T5 (tech debt):** the end-to-end suite runs Chromium only (P9). Trigger: the Staging chunk.
- **T6 (tech debt):** the Executive Producer and Crew prototypes (lines 5079, 5429) have their own
  styles; they are inventoried only through the shared tokens. Trigger: phases 6 and 7.
- **T7:** the old scratch scripts (`flow.mjs`) were never committed; nothing to delete.
- **T8:** screenshots for the review are produced by the Playwright suite (`--update-snapshots` is
  not used; these are review images, not visual-regression baselines).
- **T9:** `npm run e2e` checks that Docker services are up and prints the one command to start them
  if not.
- **T10:** body text stays 13px as in the prototype. Inputs are 14px on desktop and 16px on phones,
  so iOS does not zoom (the old platform's rule).

## Deploy-log entry

deploy-log entry: none (no environment yet).

## Rulings

Cleared to build S1–S6 on 2026-11-12 by Claude (CTO), relayed by Pedram. S7 (docs), the
scratch-branch proof and Pedram's walk come after the workflow clearance.

- **P1 = A**: the prototype's placement (switcher and user row in the sidebar).
- **P2 = A**: Reka UI.
- **P3 = A**: Lucide.
- **P4 = A**: plain CSS with Stylelint.
- **P5 = A**: the two text colours lifted to meet AA.
- **P6 = A, P7 = A.**
- **P8 = A**: "Team" / "Equipo".
- **P9 = A, P10 = A, P11 = A.**
- **P12 = A**: Pedram gives his go for the scratch-branch push that proves the e2e job red, after
  Claude clears the workflow file.
- **P13 = A.**
- **P14 = A**: the prototype's mark, replaceable later.
- **P15 = A.**
- **T1–T10** are accepted.
- **The listed dependencies are cleared**; versions below 1.0 are pinned exactly.

Conditions:
- **C1. Login tagline.** The same login serves writers and crew later, so not "Producer platform".
  Use the prototype's door-gate tagline verbatim (and report what it says), or no tagline.
- **C2. Owner role changes.** Changing a member's role to or from owner asks for confirmation in a
  `PmConfirm` dialog, covered by e2e and Vitest. Other role changes stay direct.
- **C3. E2E reliability.** Retries stay 0. If the suite is flaky, locally or on GitHub's runners,
  STOP and report: no retries, no waits by sleep, no skips. Record each CI job's duration; if the
  e2e job exceeds about 6 minutes, the review says so and what dominates.
- **C4.** These rulings are appended here.
