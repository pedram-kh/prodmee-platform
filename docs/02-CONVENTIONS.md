# 02 — Conventions

Status: v1.3 · 2026-11-24 (re-read at the phase 2 close; CH-001: the design system document) · v1.2 · 2026-11-15 (re-read at the phase 2 boundary; P2-01: the Slate door, live region) · v1.1 2026-11-13 (P1-04) · Owner: Claude (CTO)

## Repository and git

- Branches: `main` is always releasable. Work happens on `chunk/<chunk-id>-<slug>` (for example
  `chunk/p1-04-company-switcher`). Merged by fast-forward or squash after clearance.
- Commit messages: `<chunk-id>: <imperative summary>`; the docs commit is `<chunk-id>: docs`.
- Every commit passes formatting and static analysis; every pushed commit passes the full gate board.

## Backend (api/)

```
app/Domain/<Domain>/
  Models/            Eloquent models (company-owned ones use BelongsToCompany)
  Actions/           One class per use case (CreateProject, CastGreenlightVote)
  Services/          Public interface other domains may call
  Policies/
  Http/Controllers/  Thin; one resource per controller
  Http/Requests/     Validation
  Http/Resources/    JSON output
  Sicala/Tools/      Sícala tools for this domain
  Events/ Listeners/ Jobs/ Notifications/
```

- Names: tables plural snake_case; models singular PascalCase; columns snake_case; booleans `is_`/`has_`
  only when the meaning is not obvious; timestamps end in `_at`, dates in `_on`; money `*_minor`.
- Enums: PHP backed enums in `app/Domain/<Domain>/Enums`, values in English, lowercase snake_case.
- Actions are the only place that change state; controllers and Sícala tools both call actions, so the
  UI and the assistant behave the same way.
- Events are dispatched after commit (`ShouldDispatchAfterCommit`).
- Config constants (stages, checklists, deal types) live in `config/prodmee/*.php` and are exposed by a
  meta endpoint.

## Frontend (web/)

```
src/
  doors/slate/  doors/content/  doors/crew/     one folder per door
    <feature>/  views, components, store, routes
  shared/       layout, design-system, profile, feed, messages, sicala, notifications
  api/          generated client (do not edit by hand)
  i18n/         en.json, es.json (pt, fr later)
```

- Components PascalCase, one per file; composables `useX`; stores per feature with Pinia.
- No direct `fetch`/`axios` outside `src/api/`.
- Every string through `t()`; keys namespaced by door and feature (`slate.board.empty`).
- Design tokens (colours, spacing, type) in one file, ported from the current build's `style.css`.
- Accessible by default: labels on inputs, focus states, keyboard support on boards and modals.

### Design system (since P1-03)

- **The look:** `docs/DESIGN-SYSTEM.md` (adopted by Pedram, 2026-11-24, CH-001) is the design system
  for every screen: colours, type, spacing, components and Prodmee's patterns, with its token map.
  It supersedes the palette note below (the vJul23 prototype's palette): the token names stay, their
  values follow the document.
- **Tokens:** `src/shared/design-system/tokens.css` is the only file with raw values (the vJul23
  prototype's palette, AA-adjusted, until CH-001; now the design system's values). Everything else uses `var(--…)`. Stylelint rejects hex, colour
  functions, named colours and `px` outside it; z-index, font weights, families, line heights and
  letter-spacing must be tokens. The one breakpoint is `@media (max-width: 760px)`
  (`tokens.spec.ts` checks it).
- **Components:** use the `Pm*` components in `src/shared/design-system/` (button, field and
  controls, table, tabs, dialog, confirm, menu, toast, notice, card, badge, avatar, empty state,
  spinner, skeleton, page header, icon) before writing new markup. Dialog, menu and tabs are built
  on Reka UI; select and checkbox stay native.
- **Icons:** `@lucide/vue` through `PmIcon` (decorative unless labelled).
- **No static inline styles** (`vue/no-static-inline-styles`): the strict CSP blocks them when Vue
  stringifies static markup. A dynamic value is passed as a CSS custom property through `:style`.
- **Layout:** signed-in pages render in `src/shared/layout/AppShell.vue` and put their title and
  actions in `PmPageHeader`. Pages outside the shell (login, accept, status) use `CenteredPage`.
- **Fonts** are self-hosted (`@fontsource-variable/*`) and never inlined as data URIs.
- **Gallery:** `/_gallery` in development only, absent from the build (`smoke-web.sh`).
- **Since P1-04:**
  - `PmPopover`, `PmImageUpload`, `PmChipsInput`, and `PmAvatar` with a photo.
  - **Anything Reka positions** (menu, popover) styles its content **unscoped** and uses the
    `--z-dropdown` layer: Vue puts the scope attribute on Reka's wrapper, not on the content (P1-03
    F5). `expectOverlay` checks every open overlay in e2e.
  - **Uploads** go through `src/api/storage.ts` (XHR, for progress) and `useImageUpload`.
  - **Forms show the server's own field messages** under their fields (`useFieldErrors`).
  - **Country and language names** come from `Intl.DisplayNames`; the codes are fixed lists that
    match the API's (`codes.spec.ts`).
- **Since P2-01:**
  - The first door folder: `src/doors/slate/` (pages, components, the `slateStore`, composables).
  - `PmLiveRegion`: a polite, visually hidden status region for announcements (the board).
  - A value set at runtime through `:style` is a `--pm-…` custom property (tokens.spec.ts allows only
    those outside tokens.css).
  - A page that depends on the active company's role loads again when the role becomes known (on a
    direct load the company list arrives after mount; the TD-052 lesson).
- **Tests:** every component spec ends with an axe check (`src/test/axe.ts`); colour contrast is
  checked by `tokens.spec.ts` and by Playwright.

## Docs

- Kebab-case names except the fixed upper-case process files; no spaces.
- Every doc has a status line with version, date and owner.
- No doc over 100 KB (`STANDARDS.md` §5.6).
