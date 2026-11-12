# P1-03 App shell and design system — inventory

Status: Draft for review · 2026-11-12 · Author: Claude Code · Read-only (no code written)
Branch: `chunk/p1-03-shell`, cut from `main` = `origin/main` = `83298b9` (`P1-02: CI run recorded`).

PROD-DATA RISK: NONE — read-only inventory; nothing written, migrated or run against any database.

## Method

- **The prototype:** `docs/reference/prodmee-slate-content-crew-ep_vJul23l.html` (6,776 lines,
  1.7 MB).
  - Lines 8–1302 are one `<style>` block, and the body starts at 1304.
  - Four lines are huge embedded payloads, never printed in full: 1254 (an orb image), 1341 (the
    logo PNG as base64), 5079 (the Executive Producer app as a string) and 5429 (the Crew app as a
    minified React bundle).
  - Line numbers below are prototype lines unless a path is given. A sub-agent did the detailed
    sweep; I spot-checked its citations (628, 634, 645, 681, 695, 703, 827, 1342: all as cited).
- **The old platform:** `content.prodmee/prodmee-slate-web`, read only, no `.env` opened, nothing
  copied.
- **Screenshots:** the prototype was rendered in headless Chrome and driven to the Slate door through
  its own `chooseDoor()` and `setNav()` functions (`docs/reviews/P1-03-screenshots/prototype-*.png`).
- **Contrast** ratios were computed with the WCAG 2.x formula.
- **Package facts** (versions, licences, whether a library injects `<style>`) come from npm and from
  unpacking the package, not from memory.

---

## I1 — The prototype's shell and visual language

### Tokens (`:root`, lines 9–15; the only token block)

| Token | Value | Use |
|---|---|---|
| `--bg` / `--surface` / `--card` / `--card2` | #0b0d12 / #11151d / #181e2a / #232a39 | Page, sidebar and topbar, cards, inputs and raised surfaces |
| `--border` / `--border2` | #232a39 / #2e3645 | Hairlines; input and card borders |
| `--red` / `--red2` | #d23b35 / #b02f2a (hover) | The one accent: primary buttons, active nav, focus |
| `--red-glow` / `--red-glow2` | rgba(210,59,53,.10) / .18 | Active backgrounds, banners |
| `--white` / `--text` / `--text2` / `--text3` | #fff / #eff2f7 / #9aa5b8 / #5c6676 | Text tiers |
| `--r` | 6px | The default radius |

- **No light theme and no theme switch:** no `[data-theme`, `.light` or `prefers-color-scheme`.
  `color-scheme:dark` appears only on date inputs (652). D11 therefore keeps dark only.
- **Colours hard-coded outside the tokens:**
  - success #4dcc88 / #5fcf6f;
  - amber #d98a44 / #d9a544;
  - info #5599dd;
  - error #e0726c / #e0524f / #e05050;
  - gold #e9b64d (881);
  - stage colours (1342–1352): Idea #6b8299, Development #5599dd, Packaging #ccbb44, Financing
    #d98a44, Pre-production #8a86e0, Production #3fb6c9, Post #46c0a0, Delivered #5fcf6f, Archived
    #6b7686.
- **Type:**
  - Inter 300–800 and JetBrains Mono 300–600 **from Google Fonts** (line 7). Base Inter (18);
    `.mono` (22).
  - Scale in use: mono uppercase labels 8–10px/700 with 1–2.5px letter-spacing (`.sb-section-label`
    9px at 50; `.f label` 9px at 645); body 11–13.5px; inputs 14px (648); card titles 15px (589);
    topbar h1 16px/700 (81); section titles 17px (1185); empty-state title 20px (624); modal h2
    22px/800 (637); a 34px display title (452).
  - Weights by frequency: 700 > 600 > 800 > 500.
- **Radii:**
  - 6px default; 20px pills (69 uses); 8px popovers; 10px modals and toasts; 12–14px large
    cards; 3–5px tags; 50% avatars.
- **Spacing:**
  - Content padding 24px (91), 14px on phones; topbar `0 24px`.
  - Recurring gaps of 8, 9, 11 and 14px; modal paddings 28/30/22/26 (634–643).
- **Shadows:**
  - popover `0 16px 40px -12px rgba(0,0,0,.7)` (681);
  - toast `0 14px 40px rgba(0,0,0,.5)` (827);
  - menu `0 24px 50px -20px rgba(0,0,0,.8)` (273).
- **z-index ladder:** filter menu 80 (273), modal scrim 1000 (628), popover 1100 (681), sidebar
  backdrop 1150 (30), phone sidebar 1200 (705), menu button 1300 (29), toast 2000 (827), embedded
  overlay 2600 (907), door gate 3000 (879).
- **Motion:** `.15s`, `.18s` and `all .2s` transitions; the `up` keyframe, an 8px fade-in (23).
- **Breakpoints:**
  - The shell has **one: `max-width:760px`** (703–726).
  - Below it, the sidebar becomes a fixed drawer (84% wide, max 300px, slides in in .25s), a `☰`
    button and a backdrop appear, the topbar wraps (padding 10px 14px 10px 58px), forms go to one
    column, and paddings shrink.
  - Feature screens add 980, 820, 780, 640, 600 and 480.

### Shell (body 1304–1335; CSS 26–92)

```
┌──────────── 248px sidebar (surface) ───────┬──────────── main ───────────────────────────────┐
│ logo (64px head, image 36px)               │ topbar 58px: h1 · role pill · spacer · count ·  │
│ company select ("All companies")           │              actions (btn-red)                  │
│ user row: avatar · name · role  ›          ├─────────────────────────────────────────────────┤
│ VIEWING AS select (prototype only)         │ content (padding 24px, scrolls)                 │
│ VIEW  (mono 9px section label)             │                                                 │
│  ◉ Feed  ✎ Content  ▦ Slate  ◇ Sales       │                                                 │
│  ◐ Team  ↗ Share  ◍ My profile  ✉ Messages │                                                 │
│  ⚙ Settings                                │                                                 │
│ Sícala chat card                           │                                       Sícala orb│
│ ⇄ Switch to Content — writer door (dashed) │                                                 │
│ ⇄ Switch to Crew — crew door (dashed)      │                                                 │
│ PROTOTYPE · LOCAL DATA (mono 9px footer)   │                                                 │
└────────────────────────────────────────────┴─────────────────────────────────────────────────┘
```

- **Sidebar:**
  - 248px, `--surface`, sticky, full height (27–28); head 64px with a centred logo image (31–32).
  - Company select `.sb-coswitch` (383).
  - User row `.sb-user-row`: avatar, 13px name and 10px role, clickable (39–41, 882).
  - The "Viewing as" select (42–48) is a prototype stand-in for signing in. It is not a product
    feature.
  - Nav: `.nav-item` padding 9/10, gap 11. Active = `--red-glow2` background with a red 30% border.
    Icon column 18px at 14px; label 13px/600 (52–59). Count tag `.nav-tag` (826).
  - Door switch: dashed `.sb-doorswitch` buttons (896, markup 1573–1574). Footer `.sb-bottom` mono
    9px (74).
- **Topbar** (79–89): 58px, `--surface`, padding 0 24px, gap 14. It is **a page header**: title h1
  16px, a role pill (`rp-admin` red, `rp-member` blue, `rp-external` green, 82–86), a spacer, a
  mono count chip and the page's action buttons. **It holds neither the company switcher nor a user
  menu** (premise P-1).
- **Doors:**
  - A full-screen picker, "One platform · three doors" (`showDoorGate`, 5029–5053), then
    `chooseDoor`/`switchDoor` (5054, 5062).
  - Slate and Content (writer) render in the same shell; Crew opens as a full-screen overlay with
    an iframe (`openCrewDoor`, 5431).
  - The Executive Producer is per project, not a door (5081).
- **Nav per door:**
  - **Slate** ("View", 1511–1532): ◉ Feed, ✎ Content, ▦ Slate, ◇ Sales, ◐ Team (admins), ↗ Share,
    ◍ My profile, ✉ Messages, ⚙ Settings (platform admins).
  - **Slate for an external user:** no nav, only "Your projects · N" (1561–1570).
  - **Content (writer)** ("Menu", 4742–4749): ◉ Feed, ▦ My content, ⇄ Offers, ✉ Messages, ◍ My
    profile.
- **Login:**
  - The Slate and Content app has **no login screen** (premise P-5).
  - The embedded EP app has one (inside 5079): a centred 380px `.login-box` in card colour, border2,
    radius 10, padding 34, with a **3px red top bar**, logo and mono tagline above, and a language
    select below.
  - The door gate (5029) is the other centred-brand screen.
- **Screenshots:**
  - `prototype-desktop-start.png` (the door gate);
  - `prototype-desktop-feed.png`;
  - `prototype-desktop-slate-board.png`;
  - `prototype-desktop-team.png`;
  - `prototype-phone-slate.png`;
  - `prototype-phone-menu.png` (the phone drawer).

### Icons

- **Unicode glyphs** for nav and empty states (◉ ✎ ▦ ◇ ◐ ↗ ◍ ✉ ⚙ ○ ⇄ › ✕ ×; 1515–1531, 1680).
- **Inline stroke SVG** (24×24, `stroke="currentColor"`, width 2–2.2) for button icons, search and
  checks (1606, 2378, 1593; `SVG_CHECK` at 4364).
- Occasional emoji (3417). No icon font.

### Accessibility in the prototype

- About 19 `role=`/`aria-`/`tabindex` attributes in the whole file, and **no `:focus-visible`
  style**.
- Clickable `div`s with `onclick` (the nav, cards, the user row).
- Native `confirm()` for deletes (1761).
- The accessibility of P1-03 is therefore new work (D7), not a port.

---

## I2 — The old platform's style.css, and how it differs from the prototype

Source: `content.prodmee/prodmee-slate-web/src/style.css`, 244 lines, imported at `src/main.js:5`.
Everything else is in scoped `<style>` blocks. Paths below are relative to `prodmee-slate-web/`.

### Tokens and shared styles

| Group | Old value (path:line) |
|---|---|
| Surfaces | `--bg:#0a0d13 --surface:#10151e --card:#171e2b --card2:#212a3a` (`src/style.css:5`) |
| Borders | `--border:#1f2735 --border2:#2c3646` (`:6`) |
| Red | `--red:#e5252a --red2:#c61c20 --red-glow:rgba(229,37,42,.12) --red-glow2:…,.20` (`:7`) |
| Text | `--white:#fff --text:#eef2f7 --text2:#97a6ba --text3:#5a6678` (`:8`) |
| Success, info | `--ok:#34d27f` with glow .14 and border .40 (`:9`); `--info:#5aa2e6` with glow .16 and border .42 (`:10`) |
| Radii | `--r:10px --r-sm:8px --r-lg:16px` (`:11`) |
| Shadow | `--shadow:0 18px 50px rgba(0,0,0,.45)` (`:12`) |
| Spacing, type scale | No tokens: px values hard-coded throughout |
| Fonts | Inter 300–800 **from Google Fonts** (`index.html:8-10`); no monospace face. `.mono` only sets tabular numerals (`src/style.css:21`) |
| Buttons | `.btn` 13px/600, padding 11px 18px, radius `--r-sm` (`:131`); `.btn-red` (`:132`); `.btn-outline` (`:133-134`); disabled opacity .5 (`:136`); `.del-link` (`:137-138`) |
| Inputs | `.f` label 12px (`:139`); inputs on card2, padding 12px 14px, 14px, focus border red (`:140-141`); `.fsel` (`:177-179`); `.search` pill (`:174-176`) |
| Tabs | None. `.pill-row` / `.pill.on` segmented control (`:147-151`) used as tabs (`src/views/SettingsView.vue:136-138`) |
| Table | Scoped `.utable` (`src/views/SettingsView.vue:227-229`); stacked cards under 760px with `data-label` (`:241-249`) |
| Modal | Backdrop rgba(5,8,14,.84) with 6px blur (`src/style.css:154`); 640px, or 760px `.wide`, radius `--r-lg` (`:155-156`); head/body/foot padding 30px, h2 22px/800 (`:157-164`); full-screen sheet on phones (`:235-239`) |
| Toast | Bottom-centred, card2, `.err` #e0524f, `.ok` (`:201-204`) |
| Pills, badges | `.role-pill` 10px with a dot (`:72-73`), `rp-admin` / `rp-member` / `rp-external` (`:74-76`); `.badge` 9px uppercase (`:108`); `.chip` (`:193-196`) |
| Cards | `.card` radius `--r`, padding 14px, red hover border (`:87-92`); board column `.col` (`:80`); progress bar (`:95-98`) |
| Avatars | 24px circle; `.av-int` red, `.av-ext` card2; overlapping stacks (`:102-107`) |
| Empty state | padding 90px, glyph 46px at .18 opacity, title 20px (`:125-128`); `src/components/EmptyState.vue:2` |
| Spinner | None ("LOADING…" text, `src/views/ShowcasesView.vue:93`) |
| Breakpoint | One: `max-width:760px` (`src/style.css:206`). Sidebar becomes a drawer with burger and overlay (`:208-212`), 16px inputs against iOS zoom (`:230`), modal becomes a sheet (`:235-239`), bigger tap targets (`:242-243`) |
| Icons | Unicode glyphs in the nav (▦ ◇ ↗ ◐ ⚙, `src/components/AppSidebar.vue:45-57`); hand-written inline SVG elsewhere; no icon library |
| Libraries | vue, vue-router, pinia, axios, chart.js, vue-chartjs. No UI kit, headless library or CSS framework |
| Theme | Dark only; no light theme, no `prefers-color-scheme` |

### Every difference from the prototype

| Aspect | Old (`src/style.css`) | Prototype | Resolution (D2: the prototype wins) |
|---|---|---|---|
| `--bg` | #0a0d13 (`:5`) | #0b0d12 | Prototype |
| `--surface` | #10151e | #11151d | Prototype |
| `--card` | #171e2b | #181e2a | Prototype |
| `--card2` | #212a3a | #232a39 | Prototype |
| `--border` | #1f2735 (`:6`) | #232a39 (equal to card2) | Prototype |
| `--border2` | #2c3646 | #2e3645 | Prototype |
| `--red` | #e5252a (`:7`) | #d23b35 | Prototype (also the `theme-color`) |
| `--red2` | #c61c20 | #b02f2a | Prototype |
| Red glows | .12 / .20 of #e5252a | .10 / .18 of #d23b35 | Prototype |
| Text 1–3 | #eef2f7 / #97a6ba / #5a6678 (`:8`) | #eff2f7 / #9aa5b8 / #5c6676 | Prototype; text3 adjusted for contrast (premise P-2) |
| Radius | 10 / 8 / 16px (`:11`) | 6px only (`--r`) | Prototype 6px as the base; the old 3-step scale fills the gap for large surfaces (modal, sheet) |
| Success, info | `--ok`, `--info` (`:9-10`) | None | Gap: take the old ones |
| Shadow | `--shadow` (`:12`) | None as a token | Gap: take the old one (modal, menus) |
| Monospace | None | JetBrains Mono for labels, counts, meta | Prototype |
| Topbar | 64px (`:27`) | 58px | Prototype |
| Sidebar | 248px | 248px | Same |
| Phone layout | Drawer, sheet modal, 16px inputs, stacked tables (`:206-244`) | Drawer (prototype) | Prototype drawer, plus the old sheet modal, 16px inputs and stacked tables where the prototype has none |
| Focus styles | Border colour only on `:focus` | None | Neither: a visible `:focus-visible` ring is new (D7) |
| Field errors | None | None | New |
| Spinner | None | (I1) | New |

---

## I3 — Components the prototype uses across the Slate door, against the D4 base set

| D4 component | In the prototype (lines) | Notes |
|---|---|---|
| Button | `.btn` 12px/600, padding 11/18, radius 6, svg gap 8 (695–699); `.btn-red`; `.btn-outline`; small by local override (374) | Variants: primary (red), secondary (outline), ghost, danger, plus icon-only (`.shw-ico` 34px, 311–315) |
| Text input | `.f input` on card2, border2, padding 11/13, 14px, red focus border (645–652) | |
| Select | `.f select` and filter `.fsel` (202); the sidebar select (42–48) | Native `<select>` |
| Checkbox | Native with `accent-color:var(--red)` (281, 355, 375); custom `.chk-box` 18px (539–544) | |
| Form field + label + error | `.f label` mono 9px uppercase (645). **No field-error style** (only `.af-status.err`, 473) | Error style is new |
| Table | **A CSS grid, not `<table>`:** `.su-table` / `.su-row` / `.su-head` (383–407); drops columns under 980px (388) | We use a real `<table>` (semantics), styled like `.su-table` |
| Tabs | `.pill-row` / `.pill.on` (657–663), used as topbar tabs (1618); `.ct-tabs` (899–901) | Tabs look like the pill row, with ARIA tab semantics |
| Modal / dialog | Scrim rgba(5,12,22,.82) with 6px blur; card, radius 10, max 640 (`.wide` 760), **3px red top bar**; head/sub/h2 22px/close/body/foot (628–643, 694) | No focus management in the prototype |
| Dropdown menu | `.pop` / `.pop-item`, radius 8, min-width 230, popover shadow (681–686) | |
| Toast / notice | `.toast` bottom-centre, card2, radius 10, check icon (827–829); `.banner` red-glow and `.banner.green` (688–692) | Toast (transient) and Notice (inline banner) are two components |
| Card | `.card` card colour, border2, padding 13, red hover border (107–109, 587–592) | |
| Badge | `.badge` mono 8px radius 20 (602); role pills (82–86); many status pills | One Badge with tone variants |
| Avatar | Initials circle `.avatar`, `.av-int` red, `.av-ext` card2 (594–601); stacks overlap −7px with `+N` | Avatar now; the stack later |
| Empty state | `.empty-state` padding 90, glyph 46px at .18, title 20px, mono subtitle (622–625) | |
| Spinner / skeleton | **None** | New |
| Page header | The topbar itself: h1, role pill, count chip, actions (79–89) | Shell-owned (P1) |

**Used heavily in the Slate door but not in the D4 list.** None of these is needed by a phase-1
screen; each is listed with the chunk that first needs it (P6):

| Component | Prototype lines | First needed |
|---|---|---|
| Textarea | `.f textarea` min-height 64 (645–652); comments (485) | P1-04 (profile bio) |
| Kanban board/column with drag and drop | `.board` / `.col` (95–112) | Phase 2 (Slate board) |
| Filter bar + search box + clear chip | `.filterbar`, `.search` (198–207, 2376) | Phase 2 |
| Chip with remove, avatar stack | `.chips` / `.chip` (670–676); `.stack` | Phase 2 (project access) |
| Progress bar / segmented meter | `.chk-prog`, `.card-prog`, `.bp-prog` (234–249, 534, 546) | Phase 2 |
| Collapsible checklist | `details.chk-fold` (226–233, 536–544) | Phase 2 |
| Stepper | `.glp-*` (1193–1200) | Phase 3 (greenlight) |
| Stat tile | `.pfstat` (1051–1055) | P1-06 (usage) / P1-04 (profile) |
| Toggle switch | `.dl-toggle .sw` 38×22 (789–796) | Phase 2 |
| File upload / drop zone | 15 file inputs, `.upload-btn` (223) | P1-04 (files) |
| Date and number inputs | 3 date (652), 5 number | Phase 2 |
| Section heading (red mono rule) | `.heading` (610–613) | This chunk (members sections) — folded into Page header / typography utilities |
| Full-screen overlay with iframe | `.ep-overlay` (907) | Not planned (doors render natively) |

**Unnecessary from D4:** nothing. Every D4 component is used by a P1-02/P1-03 screen, except Tabs
and Avatar, which the shell and the members page will use (role tabs are not needed, but the
gallery and P1-04 profile tabs are).

---

## I4 — What the strict CSP allows and forbids for styling, and how each proposal fits

The production build carries (P1-01, `web/vite.config.ts:15-28`): `default-src 'self'; script-src
'self'; style-src 'self'; img-src 'self' data:; font-src 'self'; connect-src 'self'; base-uri
'self'; form-action 'self'; object-src 'none'`, plus `<meta name="referrer" content="no-referrer">`
(P1-02, C2).

| Thing | Allowed? | Why | Consequence for P1-03 |
|---|---|---|---|
| Bundled CSS files (Vite extracts SFC `<style>` and imported `.css` into `dist/assets/*.css`) | **Yes** | Same-origin stylesheet | Tokens file and component styles are plain CSS, extracted at build |
| `<style>` elements added at runtime | **No** | `style-src 'self'` without `'unsafe-inline'` or a nonce | No CSS-in-JS. A library that injects `<style>` is out unless the component is unused (Reka UI: only its Splitter does, `dist/utils/style.js`, and it accepts a nonce; we don't use Splitter) |
| `style="…"` attributes **parsed from HTML** | **No** | Inline style attributes need `'unsafe-inline'` | The prototype's ~380 inline `style=` (mostly in JS templates) cannot be ported as-is. **Vue's compiler can turn long static template runs into an HTML string** (static stringification), so a static `style="…"` in a template *would* be parsed from HTML and blocked. Static inline styles are forbidden by lint (`vue/no-static-inline-styles`) |
| `el.style.x = …`, Vue `:style` bindings at runtime | **Yes** | CSSOM changes are not governed by CSP | Dynamic values (a stage colour, a progress width) go through a `:style` binding that sets a **CSS custom property** (`:style="{ '--dot': color }"`), never a raw declaration in a template |
| Google Fonts `<link>` / `@import` | **No** | `style-src` and `font-src` are `'self'` | Fonts are **self-hosted**: `@fontsource-variable/inter` and `@fontsource-variable/jetbrains-mono` (OFL-1.1) bundled by Vite; `unicode-range` subsets download only what a page needs |
| Inline `<svg>` in templates / SVG components | **Yes** | DOM elements, not fetched resources | Icon components (P3) |
| `<img src="/assets/…png">`, `data:` images | **Yes** | `img-src 'self' data:` | The logo PNG (P14) |
| cdnjs scripts, `fetch` to other origins | **No** | `script-src` / `connect-src 'self'` | Nothing like the prototype's xlsx, pdf.js, Anthropic, OpenAI or IMDb calls |

- **CSP violations surface only in the production build.** The meta tag is added by a `build`-only
  plugin, and `vite dev` needs inline scripts.
- So the end-to-end suite (I5) runs against the production build and **fails a test on any
  `securitypolicyviolation`** or console error. This is the same check the P1-01 and P1-02
  throwaway scripts did by hand.

---

## I5 — Playwright in CI

### Start-up

| Piece | Locally | In CI (new job `e2e`) |
|---|---|---|
| Postgres, Redis, Mailpit | `docker compose up -d --wait` (Mailpit `axllent/mailpit:v1.33.1`, SMTP 1030, API 8030; `docker-compose.yml:59-65`) | Service containers: `postgres:16-alpine`, `redis:7-alpine` and **`axllent/mailpit:v1.33.1` (new in CI)** on the same host ports. S3 is not needed: no e2e flow touches storage |
| Database | `prodmee_e2e`, **created on demand** by `php artisan migrate --force` (Laravel creates a missing pgsql database when forced: `vendor/laravel/framework/src/Illuminate/Database/Console/Migrations/MigrateCommand.php:181-197, 240-…`), then `migrate:fresh --force` per run | Same commands; no init script change |
| Seed | Real commands, not SQL: `user:create` (Ana, owner) and `company:create` (Acme, Beta), with run-unique emails | Same |
| API | Playwright `webServer`: `php -S 127.0.0.1:<e2e api port> -t public`, env passed by Playwright (non-secret local values; `APP_KEY` generated per run; nothing reads `api/.env`) | Same |
| Queue worker | Playwright `webServer`: `php artisan queue:work` (mail goes out from the queue) | Same |
| Web | Playwright `webServer`: `npm run build` then `vite preview` (**the production build with its CSP**) on an e2e port, proxying `/api` to the e2e API port | Same |

- **Ports.** The e2e run uses its own ports (P11), so it never collides with `npm run dev` and
  `php artisan serve` on 5180/8010. `vite.config.ts` hard-codes the proxy target
  `http://127.0.0.1:8010` (`web/vite.config.ts:63-66`), so the target becomes an environment
  variable with today's value as the default.

### Reading a login code

- The test requests a code in the UI, then polls Mailpit's API (`GET /api/v1/messages`, then
  `/api/v1/message/{id}`) with `expect.poll`.
- It filters by recipient and by a `since` timestamp, and takes the 6 digits from the text body.
  This is what the P1-01 and P1-02 scratch scripts did; Mailpit's API is plain HTTP on 8030.
- Invitation links are read the same way (the 43-character token URL).

### Rate limits

P1-01's limits, set in `api/app/Domain/Identity/IdentityServiceProvider.php:45-55`, apply to every
request from 127.0.0.1:
- requesting a code: **6 per minute per IP** and 3 per 10 minutes per email;
- verifying: 10 per minute.

The suite must stay under them **without weakening them**:
- A **setup project** signs Ana in by code once and saves the browser storage (the token lives in
  `localStorage`). The desktop and phone projects reuse it.
- Only the invitee signs in per project.
- That is **3 code requests per full run**, and the per-email limit never triggers because emails
  are unique per run.

### Duration (estimate, to be measured)

- Tests: about 60–90 s for both viewports.
- The CI job overall: about 5–6 min, made up of:
  - PHP and Composer from cache, ~40 s;
  - `npm ci`, ~20 s;
  - the Playwright Chromium install, ~60 s, cached by Playwright version;
  - the build, ~15 s;
  - migrations and server start, ~10 s.
- It runs in parallel with the other four jobs, so it adds little wall-clock time.

### Avoiding flakiness

- No sleeps: Playwright locators auto-wait, and Mailpit is polled with `expect.poll`.
- A fresh database and unique emails per run; each project creates its own invitee and data.
- `workers: 1`: the projects run one after another against one API, so rate limits and ordering are
  predictable.
- `retries: 0`, so a flaky test fails and is investigated rather than hidden. A trace and
  screenshots are kept on failure and uploaded as a CI artifact.
- Assertions on roles and text, not CSS selectors (`getByRole`, `getByLabel`), which also tests
  accessibility.
- Every page visit runs an axe check (`@axe-core/playwright`, with colour contrast in a real
  browser), plus the console and CSP listener from I4.

---

## Premises overturned or qualified

- **P-1. The prototype has no top bar with a company switcher and user menu.**
  - The switcher, the user row and the door switch live **in the sidebar**. The topbar is a page
    header (title, role pill, count, actions).
  - D5 says "top bar with the company switcher and the user menu", while D2 says the prototype wins
    visually.
  - **Plan question P1.**
- **P-2. The prototype's colours fail WCAG AA (D7) in two places:**
  - `--text3` #5c6676, used for every mono label, meta line and placeholder: 2.47:1 on card2, 2.88:1
    on card, 3.35:1 on bg. AA needs 4.5:1 for small text.
  - Red as text (#d23b35 on card 3.51:1, on card2 3.02:1).
  - White on the red button passes (4.75:1), and `--text2` passes everywhere (≥5.78:1).
  - The nearest passing values are `#8a919e` for text3 (≥4.53:1 on every surface) and `#de706c` for
    red-as-text (≥4.54:1).
  - **Plan question P5.**
- **P-3. The prototype loads from other origins:** Google Fonts (7), cdnjs (3561, 3900) and AI
  APIs. All of these are impossible under the CSP and none is needed: the fonts are self-hosted.
- **P-4. The prototype's ~380 inline `style=` attributes cannot be ported.** Vue's static template
  stringification would turn static ones into parsed HTML, which the CSP blocks. A lint rule forbids
  them; dynamic values become CSS custom properties set by `:style`.
- **P-5. There is no Slate login screen in the prototype.** The login page takes the EP app's
  `.login-box` (3px red top bar, centred card) and the door gate's logo and mono tagline.
- **P-6. The prototype's tables are CSS grids and its tabs are a pill row.** P1-03 keeps the look
  with real semantics: a `<table>` and an ARIA tablist.
- **P-7. The prototype's nav would mostly be dead controls today.** Feed, Content, Slate, Sales,
  Share, My profile, Messages and Settings are not built. Per D5, the nav shows only Home and the
  members page.
  - The door switch shows nothing while the user has one door.
  - The Sícala card and orb are not shown until P1-06.
  - The "Viewing as" select is a prototype device, not a feature.
- **P-8. The prototype has no focus styles and almost no ARIA.** Keyboard and screen-reader support
  is new work (D7), not a port.
- **P-9. The e2e suite must live with P1-01's per-IP code limit (6 per minute).** The design signs in
  once per user and reuses browser storage; the limits are not relaxed for tests.
- **P-10. TD-018 (D9) needs both `lang/en/validation.php` and `lang/es/validation.php`.**
  `TranslationsTest` (P1-01) requires the same keys in every locale, and English validation messages
  come from the framework today, not from `lang/en`.
