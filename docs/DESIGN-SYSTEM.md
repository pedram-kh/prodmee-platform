# Prodmee design system

Status: v2.0 · 2026-12-08 (CH-012: §12, the content marketplace hidden while `content.enabled` is off; the unavailable page; the console's per-company hint) · v1.9 · 2026-12-06 (P4 run 1: §11 Content: the Content door, the stage meter, the story card, materials rows, Discover) · v1.8 · 2026-12-06 (CH-011: the task card opens on a click, no ⋯ menu; "+ Add a task"; several people on a task; collapsible board columns; the month cell adds a timed hour; Delivery's own colour; the greenlight button's height, its confirmation and Cancel greenlight; the partner icon) · v1.7 · 2026-12-01 (CH-010 Part C: Subscribe on the Calendar page, its dialog; the company's switch in Settings) · v1.6 · 2026-12-01 (CH-010 Part B: the Calendar item; the month grid, the week and day time grid, the agenda, the event chip and the six event-type colours) · v1.5 · 2026-12-01 (CH-010 Part A: the Tasks item and its count badge, the Tasks page, a project's Tasks tab, Home's "Due this week", the time zone on My profile) · v1.4 · 2026-11-30 (CH-008: groups on the Team page and the People tab, the Group filter; CH-009: the greenlight pill names itself, the production type: the Details row, the Prod type filter, the card tag's meaning) · v1.3 · 2026-11-30 (CH-007: the prototype's blue-tinted dark surfaces; the Slate page and its tabs; the board's Archived column; Greenlight a header button and its own page; Sícala over the page; §12 moves) · v1.2 · 2026-11-27 (P3: the Greenlight tab and pages, the wide dialog `lg`, the greenlight status kinds) · v1.1 · 2026-11-24 (CH-001: corrected to the app; Rule 0) · v1.0 · 2026-11-24 · Owner: Claude (CTO) · Decision-maker: Pedram

The look of every Prodmee screen. Adopted by Pedram on 2026-11-24 from the Catalyst design system, with Prodmee's red as the one accent and Prodmee's logo. Tokens are CSS custom properties in `web/src/shared/design-system/tokens.css`; components are the `Pm*` components. The two reference screens are kept in `docs/design/` (`board.png` and `project-page.png`, added by Pedram); they show layout and style only, and the names, numbers and texts in them are sample content.

**Character:** dark-first, quiet, dense, flat. Near-black blue-tinted surfaces (the vJul23 prototype's, CH-007 F1), one red accent (Prodmee red), 1px borders instead of shadows, Inter throughout. Confident, not loud. Productive, not decorative.

---

## 1. Principles

0. **Nothing shown is removed (Pedram's rule, 2026-11-24).** A restyle changes how a screen looks, never what it shows. Every field, image (the cover included), count, person and action a screen shows today stays shown. Nothing is removed, hidden, shortened or merged, and nothing is moved to another place, unless Pedram says so for that specific item. Moves he has approved are listed in section 12.
1. **One accent.** Prodmee red is the only brand colour in the UI. Everything else is neutral or a status colour.
2. **Borders, not shadows.** Surfaces are separated by a 1px border and a small step in fill. The only shadow in the system is on overlays (menus, dialogs).
3. **One primary action per view.** Never two primary buttons on one screen.
4. **Status is a pill.** A dot plus a word on a tint. Never a bare coloured chip, never colour alone.
5. **Hierarchy by weight and colour before size.** At most three type levels on one screen.
6. **Use the scales.** No spacing, radius, font size or colour outside the tokens below.
7. **Every async surface has four states:** loading (skeleton), empty, error, loaded.
8. **Dark now, light later (Pedram, 2026-11-24).** Only the dark theme is built. Tokens are written so a light theme can be added without touching components; the light values below are the target, not built yet.

---

## 2. Colour

### 2.1 Tokens

Status and accent **fills** are the same value in both themes. Only neutrals and text-on-tint colours differ between themes.

| Token | Dark (default) | Light | Use |
| --- | --- | --- | --- |
| `bg-canvas` | `#0b0d12` | `#f4f4f5` | Page background, input fill |
| `bg-sidebar` | `#11151d` | `#fafafa` | Side navigation |
| `bg-topbar` | `#141922` | `#ffffff` | Top bar |
| `bg-surface` | `#181e2a` | `#ffffff` | Cards, tables, panels |
| `bg-surface-raised` | `#232a39` | `#f4f4f5` | Menus, dialogs, tooltips, hover rows |
| `border-default` | `#2b3344` | `#e4e4e7` | Card, input and divider borders |
| `border-strong` | `#384154` | `#d4d4d8` | Emphasised borders, hover on inputs |
| `text-primary` | `#ededed` | `#18181b` | Body and headings |
| `text-secondary` | `#a0a0a8` | `#52525b` | Sublines, labels, table headers |
| `text-tertiary` | `#9399a6` | `#6b6b74` | Captions, placeholders, timestamps |
| `text-on-accent` | `#ffffff` | `#ffffff` | Label on a red fill |
| `text-inverse` | `#ffffff` | `#ffffff` | Text on strong coloured fills |
| `accent` | `#d23b35` | `#d23b35` | Primary button fill, checked controls |
| `accent-text` | `#e5736e` | `#b3302b` | Accent used as text, icon or border |
| `accent-subtle` | `#3a1917` | `#fbe9e8` | Active nav item, selected row |
| `status-success` | `#34c77b` | `#34c77b` | Fill and dot |
| `status-info` | `#4c8dff` | `#4c8dff` | Fill and dot |
| `status-warning` | `#f5a524` | `#f5a524` | Fill and dot |
| `status-danger` | `#f0506e` | `#f0506e` | Fill and dot |
| `status-neutral` | `#a6abb6` | `#a6abb6` | Fill and dot |
| `status-ai` | `#8b6cff` | `#8b6cff` | Fill and dot (machine-generated content) |
| `shadow-overlay` | `0 12px 32px #0000008c` | `0 12px 32px rgba(24,24,27,0.14)` | Menus and dialogs only |

**Status text on its own 15 % tint** (the pill label colour):

| Tone | Dark | Light |
| --- | --- | --- |
| success | `#34c77b` | `#16794a` |
| info | `#70a4ff` | `#2457c5` |
| warning | `#f5a524` | `#9a5b00` |
| danger | `#f5809a` | `#bf2a48` |
| neutral | `#a6abb6` | `#52525b` |
| ai | `#aa94ff` | `#6240d8` |

**Tints:** status pill background = status fill at 15 %. Applied filter chip = accent at 8 %. Warning banner = warning at 10 to 15 % with a 1px warning border.

**CH-007 F1 (Pedram, 2026-11-30):** the dark theme's surfaces are the prototype's blue-tinted darks
(vJul23 L11–L12: canvas `#0b0d12`, sidebar `#11151d`, card `#181e2a`, raised `#232a39`); the top bar
`#141922` sits between sidebar and card; the borders keep CH-001's step above the raised fill,
tinted blue (`#2b3344`, `#384154`; the prototype's border equals its raised fill, so raised
surfaces would lose their edge). Four text tones are lifted so every pair stays AA on the bluer
raised fill: text-tertiary `#9399a6` (was 4.19), and on their 15 % tints over the raised fill
danger `#f5809a`, ai `#aa94ff`, neutral `#a6abb6`. Flat style, 1px borders, Inter, the red accent,
spacing and motion are unchanged; tokens only, no per-screen overrides; the light theme is not
touched.

**Optional tag palette** (for user-defined categories, never for status): `#8b6cff`, `#34c77b`, `#4c8dff`, `#f5a524`, `#3ecf9e`, `#f472b6`.

**Stage colours** (the eight project stages, as a pill: dot, word, 15 % tint): idea = neutral, development = info, packaging = ai violet `#8b6cff`, financing = warning, pre-production = pink `#f472b6`, production = teal `#3ecf9e`, post-production = success, delivered = success. Two stages share a colour, so the word is always shown.

**Brand red and danger.** The accent `#d23b35` and `status-danger` `#f0506e` are close. Red as the accent means the main action or the current item. An error or a destructive action always carries an icon and words as well, never colour alone.

### 2.2 CSS variables

```css
:root,
[data-theme='dark'] {
  --bg-canvas: #0b0d12;
  --bg-sidebar: #11151d;
  --bg-topbar: #141922;
  --bg-surface: #181e2a;
  --bg-surface-raised: #232a39;
  --border-default: #2b3344;
  --border-strong: #384154;
  --text-primary: #ededed;
  --text-secondary: #a0a0a8;
  --text-tertiary: #9399a6;
  --text-on-accent: #ffffff;
  --text-inverse: #ffffff;
  --accent: #d23b35;
  --accent-text: #e5736e;
  --accent-subtle: #3a1917;
  --status-success: #34c77b;
  --status-info: #4c8dff;
  --status-warning: #f5a524;
  --status-danger: #f0506e;
  --status-neutral: #a6abb6;
  --status-ai: #8b6cff;
  --status-success-text: #34c77b;
  --status-info-text: #70a4ff;
  --status-warning-text: #f5a524;
  --status-danger-text: #f5809a;
  --status-neutral-text: #a6abb6;
  --status-ai-text: #aa94ff;
  --shadow-overlay: 0 12px 32px #0000008c;
}

[data-theme='light'] {
  --bg-canvas: #f4f4f5;
  --bg-sidebar: #fafafa;
  --bg-topbar: #ffffff;
  --bg-surface: #ffffff;
  --bg-surface-raised: #f4f4f5;
  --border-default: #e4e4e7;
  --border-strong: #d4d4d8;
  --text-primary: #18181b;
  --text-secondary: #52525b;
  --text-tertiary: #6b6b74;
  --accent-text: #b3302b;
  --accent-subtle: #fbe9e8;
  --status-success-text: #16794a;
  --status-info-text: #2457c5;
  --status-warning-text: #9a5b00;
  --status-danger-text: #bf2a48;
  --status-neutral-text: #52525b;
  --status-ai-text: #6240d8;
  --shadow-overlay: 0 12px 32px rgba(24, 24, 27, 0.14);
}
```

### 2.3 Rules

- Never a raw hex in a component. Always a token.
- The label on a red fill is white (`text-on-accent`, 4.75:1). Near-black on the red is 4.14:1 and is never used.
- Red as text, icon or border uses `accent-text` (dark `#e5736e`, 5.2:1 or better on every dark surface; light `#b3302b`), not the fill value.
- All text pairs meet WCAG AA (4.5:1). Borders are decorative and sit below 3:1 by design.
- Dark only for now. When the light theme is built: binary (dark or light), dark on first visit, the choice persisted and applied before first paint.

---

## 3. Typography

**Typeface:** Inter (the self-hosted variable font already in the app), weights 400 / 500 / 600 / 700. **Mono:** JetBrains Mono, for codes, IDs and technical values only. No other families.

| Style | Size / line | Weight | Tracking | Use |
| --- | --- | --- | --- | --- |
| Display | 28 / 36 | 500 | 0 | Page title |
| H1 | 26 / 32 | 500 | 0 | Hero title on focused screens |
| H2 | 22 / 28 | 600 | 0 | Section title, KPI value |
| H3 | 18 / 24 | 600 | 0 | Card title, empty-state headline |
| H4 | 15 / 20 | 600 | 0 | Panel and group title |
| Body | 14 / 20 | 400 | 0 | Default text |
| Body strong | 14 / 20 | 500 | 0 | Row primary text, emphasis |
| Body small | 13 / 19 | 400 | 0 | Secondary text, dense rows |
| Caption | 12 / 16 | 400 | 0 | Sublines, helper text, timestamps |
| Caption strong | 12 / 16 | 500 | 0 | Table header, labels |
| Overline | 11 / 14 | 600 | +0.6px | Section label, uppercase |
| Chip | 10.5 / 14 | 700 | +0.4px | Small uppercase tag |
| Button | 14 / 20 | 500 | 0 | Secondary, soft, ghost, danger |
| Button primary | 14 / 20 | 600 | 0 | Primary |
| Mono | 13 / 20 | 500 | 0 | JetBrains Mono |

```css
:root {
  --font-sans: 'Inter Variable', 'Inter', system-ui, sans-serif;
  --font-mono: 'JetBrains Mono Variable', 'JetBrains Mono', ui-monospace, monospace;
}
```

The self-hosted fonts (`@fontsource-variable/inter` and `@fontsource-variable/jetbrains-mono`,
imported in `web/src/shared/design-system/base.css`) register the families `Inter Variable` and
`JetBrains Mono Variable`; the plain names are fallbacks. (Corrected against the code, CH-001.)

**Rules**

- Body is 14px. Do not raise it to 16 for app screens.
- Never centre body text. Left-align.
- Truncate long text with an ellipsis and show the full value in a tooltip.
- Make sure the font reaches utility classes and teleported overlays (menus, dialogs, tooltips). Component libraries often reset these to their own default family.

---

## 4. Spacing, radius, elevation

**Spacing (4px unit).** Use only these values.

| Token | px |
| --- | --- |
| `space-1` | 4 |
| `space-2` | 8 |
| `space-3` | 12 |
| `space-4` | 16 |
| `space-5` | 20 |
| `space-6` | 24 |
| `space-8` | 32 |
| `space-10` | 40 |
| `space-12` | 48 |
| `space-16` | 64 |

**Radius**

| Token | px | Use |
| --- | --- | --- |
| `radius-sm` | 4 | Checkbox |
| `radius-md` | 6 | Small tags |
| `radius-lg` | 8 | Buttons, inputs, selects, nav items |
| `radius-xl` | 10 | Cards, banners, panels, menus, dialogs |
| `radius-2xl` | 12 | Large containers, bottom sheets |
| `radius-full` | 999 | Pills, avatars, toggles |

**Elevation:** none on cards, top bar or sidebar. `shadow-overlay` on menus, dialogs and popovers only.

---

## 5. Layout

Designed at 1600 wide.

| Element | Value |
| --- | --- |
| Sidebar | 280 wide, `bg-sidebar`, 1px right border, no shadow |
| Top bar | 65 high, `bg-topbar`, 1px bottom border, no shadow |
| Content padding | 32 on every side |
| Content width | Fills the available width. No centred max-width column |
| Right panel | 360 wide, 24 gutter from the main column |
| Card grid | 4 columns, gap 20 |
| Two-pane (inbox) | List 460, detail fills the rest, full bleed, no outer padding |
| Dialog | 640 default, 880 wide (`size="lg"`, `--dialog-w-lg`; P3: one column, full screen on phones) |
| Side drawer | 480 detail, 640 editing |

**Responsive:** one breakpoint, 760 px, as today (`@media (max-width: 760px)`, checked by `tokens.spec.ts`). At phone width the sidebar becomes a drawer opened from the top bar's menu button, as today; the navigation stays in it. Card grids drop to fewer columns and the right panel stacks under the main column at that one breakpoint. (Corrected to the app, CH-001: no tablet width, no bottom tabs.)

### Page patterns

- **Page header.** Display title, a caption-size secondary line under it, the primary action right-aligned as a 40-high primary button.
- **Filter row.** Select-filter chips on the left, status tabs with counts as pill toggles, search input right-aligned or full width.
- **Data table.** Inside a card. Header row 34 high. Rows carry primary text plus a caption subline. Status as a pill. Row action at the far right. Footer reads "Showing x of y".
- **Detail page.** Breadcrumb, title, status pill and actions in the header. Underline tabs with count badges. Main column plus the 360 right panel for facts and next steps.
- **Card grid.** Bordered cards, no shadow, avatar or thumbnail at the top, chips at the bottom.
- **Two-pane messaging.** List rows: avatar, unread dot, name, time, one-line preview, unread count. Thread: own bubbles in the accent, composer with attach and send.
- **Sign-in.** Centred card, logo above, form 360 wide at most.
- **Wizard.** Progress indicator at the top, one task per step, steps labelled, save and continue later.

---

## 6. Components

### Button

| Variant | Fill | Label | Border | Use |
| --- | --- | --- | --- | --- |
| Primary | `accent` | `text-on-accent` (white), 600 | none | The one main action |
| Secondary | transparent | `text-primary` | 1px `border-strong` | Other actions |
| Soft | `accent-subtle` | `accent-text` | none | Positive secondary action |
| Ghost | transparent | `text-secondary` | none | Tertiary, inside rows and cards |
| Danger | transparent | danger text | 1px `status-danger` | Destructive actions |
| Success | `success-subtle` | `success-text` | none (`success-line` on hover) | Acceptance actions (P3 walk F2; widened by Pedram after the P4 run 2 walk, V1, 2026-12-07): yes votes, "Intake complete, to Initial review", "Send to the greenlight committee", **Grant** (an access request) and the writer's **Accept** (an offer). Decline, Revoke and Withdraw keep their variants. Not the page's filled primary: a page still has at most one filled primary (the writer's story page: none in the requests list, its one primary is the editor's Save; the offer room: Accept is Success, so no filled primary). `success-text` on `success-subtle` 7.65:1 (`tokens.spec.ts`) |

**At most one filled primary per page** (principle 3). Every other positive action on that page uses
Soft: on the project page "Share with client" is the one primary and the comment form's "Post" is
Soft. A page with no main action has no primary; one is not added for its own sake. Soft in the
dark theme: `accent-text` on `accent-subtle`, 5.26:1.

Sizes: **Md 40** high (default), **Sm 32** high. Radius 8. No uppercase. Disabled is reduced opacity, not a different colour. Icon-only buttons are square and always carry a tooltip and an accessible label. A submitting button shows a 14px inline spinner.

### Input, select, textarea

40 high, `bg-canvas` fill, 1px `border-default`, radius 8. Focus: border turns `accent-text`. Label sits above the field, never floating inside it. Placeholder in `text-tertiary`. Errors under the field in danger text, announced to assistive tech. Selects with more than 8 options are searchable.

### Select-filter chip

Closed: looks like a compact select. **Applied:** accent 8 % tint, accent border, the chosen value in `accent-text`, and an x to clear.

### Checkbox and toggle

Checkbox 18 square, radius 4, accent fill with a white check. Toggle 32 × 18, accent when on.

### Status pill

Fully rounded. 6px dot in the status fill, label in the status text colour, background the status fill at 15 %. Six tones: success, info, warning, danger, neutral, ai. One table in code maps every status value to a tone and a label. No status ships as an unmapped coloured chip.

Suggested mapping: approved, active, connected = success. Awaiting, pending, paused = warning. Declined, rejected, changes requested, cancelled = danger. In progress, sent, completed = info. Draft, archived, ended = neutral.

### Chip

Small, fully rounded or radius 6, Chip text style, `bg-surface-raised` fill or a tag-palette tint. For categories and attributes, not for status.

### Card

`bg-surface`, 1px `border-default`, radius 10, padding 20, no shadow. Title in H3 or H4.

### Navigation item

44 high, radius 8, icon plus label. Default: `text-secondary`. Hover: `bg-surface-raised`. **Active:** `accent-subtle` fill, 1px accent border, label and icon in `accent-text`.

**Count badge** (CH-010, new): a nav item may end with a count, a small pill at the row's end: `accent-subtle` fill, `accent-text`, Caption semibold, tabular figures, at least 24 wide; "99+" above 99; hidden at 0. Its accessible name says what it counts ("3 open tasks"). Today only Tasks (my open tasks); it refreshes on the notifications poll, never on a timer of its own.

### Top bar

Keeps today's content: on phones the menu button that opens the drawer; the page's own header (its title, count and actions); the notification bell with its red count badge on the right. The account menu (with sign-out) stays in the sidebar, as today. No global search: it is a feature, not a restyle (TD-072, when Pedram asks). No theme toggle while only the dark theme is built (TD-071). (Corrected to the app, CH-001.)

### Tabs

Underline style. Active tab in `text-primary` with a 2px accent underline. Optional count badge after the label.

### Table

No zebra striping. 1px row dividers in `border-default`. Row hover uses `bg-surface-raised`. Header in Caption strong, `text-secondary`. Server-side pagination and sorting.

### Banner

Tinted background (status fill at 10 to 15 %), 1px border in the status colour, radius 10, optional title and one action. For gates and warnings that block or explain a page state.

### Avatar

24, 32 or 40, fully rounded. Initials fallback on an accent fill with `text-on-accent`.

### Menu, dialog, tooltip

`bg-surface-raised`, radius 10, `shadow-overlay`. Dialogs are for decisions. Editing happens in a side drawer or on a page, not in a dialog. On mobile, dialogs that hold forms become bottom sheets.

### Toast

Bottom-right, at most 3 stacked. Auto-dismiss after 4 seconds (success, info) or 8 seconds (warning). Errors stay until dismissed. Icon, message, optional action.

### Empty state

Centred large icon on a soft circle, H3 headline, one secondary sentence, one primary action. Every list, table and column has one.

### Loading

Skeletons shaped like the content they replace. No full-page spinners between routes.

### File upload

Dashed 1px `border-strong` drop area, radius 10, icon, one line of prompt text, file-type and size hint in caption.

---

## 7. Icons

One line-icon set for the whole product. Sizes 16 (dense), 20 (buttons, nav), 24 (prominent). Colour is `currentColor`. Never mix sets.

## 8. Motion

| Thing | Duration |
| --- | --- |
| Hover, focus, active | 150ms |
| Drawer, dialog, toast in | 200ms ease-out |
| Sidebar collapse | 250ms ease-in-out |
| Route change | none |

Nothing longer than 250ms, with one exception below. Motion is functional only. Respect
`prefers-reduced-motion`.

**The one exception: the client showcase's turn** (approved by Pedram from the mockup, 2026-11-26;
CH-003). When the carousel's centre changes, the cards turn and move in at most 480ms
(`--t-carousel`, `--ease-carousel`), transform and opacity only; the glow under the centre card
cross-fades in the same time. Nothing moves on its own, ever. Under `prefers-reduced-motion: reduce`
there is no transition: the centre changes at once. Nothing else may be longer than 250ms.

**Icon hover and press** (approved by Pedram, 2026-11-25). One rule in the shared button and one in
the sidebar's menu item; no per-page CSS, no floating or idle animation; tooltips unchanged.

| Where | Hover | Press | Timing |
| --- | --- | --- | --- |
| Icon-only button (the icon) | `scale(1.1) translateY(-2px)` (`--icon-hover`) | `scale(0.96)` (`--icon-press`) | 150ms ease, transform only |
| Sidebar menu item (the icon only; the row and its label do not move) | `scale(1.06)` (`--nav-icon-hover`), no lift | none | 150ms ease, transform only |

Transform only, so nothing around the icon moves. Not on a disabled button. Under
`prefers-reduced-motion: reduce`, no transform. Shown in `/_gallery` ("Icon hover and press").

## 9. Writing

- Sentence case everywhere: buttons, headings and tabs.
- No em dashes. Use a full stop, a comma or "and".
- Say what happens next.
- Buttons start with a verb.
- Numbers as digits.
- No emoji in UI text.

## 10. Accessibility

- WCAG 2.1 AA. 4.5:1 for text, 3:1 for large text.
- Every interactive element is reachable by keyboard, with a visible 2px focus ring. Never remove the outline without a replacement.
- Colour is never the only signal (pills have a dot and a word).
- Icon-only buttons have an accessible label. Every input has a label.
- Form errors are announced through a live region.
- Skip-to-content link on every page.

---

## 11. Prodmee patterns

### Logo

The sidebar's head shows the company's own logo, or its name when it has none, as today (P1-07); with no company, Prodmee's logo (`web/src/assets/prodmee-mark.png`). "Powered by Prodmee", with the Prodmee logo, stays at the bottom of the sidebar, as today. The company switcher and the person stay under the head. (Corrected to the app, CH-001, Pedram: A.)

### Project card (board, lists)

A card in the system's card style with a 2px accent line on top. From top to bottom, and nothing of today's card is dropped:

1. **Cover**, the wide image as today (16:7), flush to the card's edges. No cover: no image row.
2. **Label row:** a 6px accent dot, format and genre in `accent-text` (Caption strong), the production type's chip (CH-009 F11d: "Coprod" for Co-production, "Service" for Service, nothing for Proprietary; for the company and its partners), and at the far right a round 28px button on `accent-subtle` that opens the move menu.
3. **Owner company's name** (Caption) on a project another company shares with you.
   P3 walk F7: under them, the project's **greenlight status pill** (status table; `passed` reads
   "Not approved"; CH-009 F10: it names itself, the gavel and "Greenlight · In progress", the word
   once where it is the prefix, as Spanish "Luz verde") when it has a pipeline, for the project's own company only (never an external, a
   partner or a client page). On the Projects list the same pill follows the Coprod chip.
4. **Title** (15 / 20, 600), a link to the project.
5. **Hook**, the tagline or logline, Caption, two lines at most.
6. **Inset strip** (`bg-surface-raised`, radius 8, padding 8 × 10): the people stack with "+N" on the left, the budget band on the right.
7. **Progress:** a 4px bar in the accent with its percentage, when anything is ticked.

Keyboard hint, drag and the move menu behave as today.

### The Slate page (CH-007 F4)

One navigation item, **Slate** (EN and ES), replaces Board, Projects and Greenlight. Its pages have
a tab row at the top, above the page header: **Board | List | Greenlight** (ES Tablero | Lista | Luz
verde), the underline look of the tabs (§6), as links (`SlateTabs.vue`): each tab keeps its own
address (`/slate`, `/projects`, `/greenlight`), so links, Back and reloads work as before; the
current tab carries `aria-current="page"`. Board and Greenlight are shown to owners, admins and
members (the old items' rule); an external's Slate has List only and opens on it. The Slate item is
current on every page under it (a project and its edit page included). Sales stays its own item.

### Board

Page header (Display title, a caption line with the count, "New project" as the one primary button). Filter row: search, format, genre, People, More filters, Clear, "N shown"; an applied filter uses the applied-chip style. Eight columns, each headed by its stage pill and count; the board scrolls sideways.

**Archived (CH-007 F2; prototype L1351 "Archived / dropped"):** a ninth, last column, headed by a
neutral pill "Archived" and its count, collapsed by default to a narrow column
(`--board-col-collapsed-w`, 168) with a Show / Hide button (`aria-expanded`); expanded, it loads its
cards (with the board's filters) and is as wide as a stage column. A card dropped in asks first
(the confirm dialog), then is archived; an archived card dropped on a stage is restored onto that
stage (one request). The keyboard (Space, arrows, Space) and the card's ⋯ menu ("Archive"; on an
archived card, every stage) do the same. Only a card the API marks `canArchive` (owners and admins of
its company, the existing archive and restore rules) may cross it; for anyone else Archived is not a
drop target and is not offered. The phone's stage strip has "Archived · n" last. Archived is never a
stage. The List keeps its "Archived" filter.

### Project page

The detail-page pattern, with tabs (approved by Pedram, 2026-11-24):

- **Action row:** Back to board, the Greenlight button (CH-007 F6), Edit, Archive (or Restore), and "Share with client" as the one primary button; each shown to the same people as today. **The Greenlight button** (prototype L2478–L2480), for the project's own company only (never an external, a partner company or a client page): "Start greenlight" (Soft, with the gavel icon) when the project has none and the person may start one; once a pipeline exists, its status pill as a button that opens the pipeline page. On desktop it sits in the header tools after Back; on phones it sits whole in the header card beside the stage pill (the phone's top bar keeps four icon tools beside the title, TD-073). Nothing starts by itself. "Auto-fill from documents" stays on the Edit page, as today (corrected to the app, CH-001).
- **Header card:** the cover as a large image with the format, genre and co-production line, the title (Display) and the stage pill on it; under it the eight-stage bar, the current stage marked in the accent.
- **Tabs** (underline style, counts where a list has items): Overview, People and partners, Documents, Budget, Talent, Pre-production, Production, Post-production, Delivery, Distribution. A tab is shown only to those who see that section today. (P3's Greenlight tab moved to the header's Greenlight button and its own page, CH-007 F6; an old `?tab=greenlight` link opens that page.) A tab may carry a status pill from the status table after its label.
- **People and partners:** the project's people and its partner companies, and, on a project another company shares with yours, the shared-project panel ("Shared by …", your own people on it, Leave co-production) at the top of this tab.
- **Overview:** main column with the hook (tagline and logline), Concept, Why now, References, Cast and participants, Packaging, Internal notes (marked Internal), Comments with the comment box; a 360 right panel with Details, Production checklist and Links.
- **Production checklist** (an accordion, §12): each phase is a row with its name, its count and a
  chevron. The phase of the project's stage opens at first, the others are closed: a stage opens the
  phase of the same name (Development, Financing, Pre-production, Production, Post-production);
  **Idea and Packaging open Development**; **Delivered opens Delivery**. What the person opens is
  kept while they stay on the project; nothing is stored. (`web/src/doors/slate/checklistPhase.ts`.)

### Greenlight (P3)

- **Where (CH-007 F6):** the pipeline page `/greenlight/:projectId`, the one pipeline page for
  everyone who may view it (opened from the project page's Greenlight button, a row of the list, a
  notification or Sícala; an approver or committee member not on the project sees the project's
  title, format and genre only, C1); the Greenlight list `/greenlight`, the Slate page's Greenlight
  tab, for owners, admins and members (the data-table pattern: project, stage, status pill, "Waiting for your
  vote", updated; stage and status filters).
- **Walk wording (F3, F4):** a "no" vote reads **Don't approve** (ES No aprobar) at every stage; the
  approver block reads "Approvers · n of m voted" and "Waiting for … to vote."; "Send to the
  greenlight committee" is always shown at Ready, disabled with "n items left to answer" until the 22
  are answered (F6).
- **The pipeline:** a vertical six-step stepper (decided, current, not approved, later); the current
  stage opens by itself. Submission (intake progress, approvers), the vote blocks (the pool by name with
  a vote pill, "n of pool", the stage's own words for yes and no, Close vote now for owners and admins),
  the four quadrants (P3 walk D1–D3: each person's own Strong / OK / Weak and note, everyone's shown by
  name with a count line such as "2 Strong, 1 OK", then the person's own controls; files of the
  `greenlight` collection per quadrant), Ready (the
  22-item check-list, Send, Needs development), the committee (the dossier, Greenlit, Reopen, Not
  approved here, Reconsider), the decision log and the notes.
- **One primary:** on the project page the primary stays "Share with client" (§6), so "Start
  greenlight" is Soft there; on the pipeline page the pipeline's main action is the primary.
- **Status pills** (status table): `greenlight.open` In progress (info), `greenlight.greenlit` Greenlit
  (success), `greenlight.passed` **Not approved** (danger; Pedram, 2026-11-27: the stored `passed` is
  never shown as "passed"); votes yes (success), no (danger), abstain (neutral), waiting (warning);
  scores strong (success), ok (warning), weak (danger); check-list results pass (success), flag
  (warning), N/A (neutral).
- **Dialogs:** the intake form and the check-list are wide dialogs (`lg`), full screen on phones, one
  column so nothing scrolls sideways; no "Step 1 / Step 2" titles (P7 = A).
- **Team page:** a "Greenlight committee" chip on members who sit on it; owners and admins add or remove
  from the row's actions. CH-007 F8: on their own row too ("Add me to the committee" / "Remove me
  from the committee"); the other controls stay off your own row (F3). C2 stands (the last member who
  counts cannot leave while a committee vote is open). Nothing on the row moved.

### Sícala's panel (CH-007 F9)

On desktop the open panel floats over the page with the overlay shadow; the page keeps its full
width (it no longer narrows beside the panel, which replaces P1-07 P13 = B). It stays non-modal:
the page under it is usable, Escape and ✕ close it. Phones: unchanged (full screen, modal).

### Sícala's costs (CH-007 F7)

A company sees money amounts only when a platform admin has switched on `sicala.show_costs` (off by
default; docs/feature-flags.md). Otherwise the API sends none, and the screens show percentages:
the usage page's budget line reads "N% of this month's allowance used", the Cost figure becomes
"Allowance used", each breakdown's Cost column becomes "Share of the month" (the row's share of the
month's use), Recent activity has no Cost column and the price note is not shown; the monthly
budget field is not shown. The document, auto-fill and transcription notes say "about N% of this
month's allowance". The platform admin console always shows the real costs.

### Groups (CH-008)

- **Team page:** a "Groups" section for owners and admins between the members and the invitations:
  each group as a card (name; "n people · n projects"; Rename and Remove as icon buttons), its
  people as chips with a remove ×, and an "Add a person…" select of the active owners, admins and
  members not in it (never an external). New group and Rename in one dialog. Removing asks first,
  naming the projects and people it affects. Each member row carries a neutral chip per group
  (owners and admins: everyone's; a member: their own row only).
- **People tab:** each person once; those a group brings marked "via Mexico" (Caption, text-tertiary;
  "also via Mexico" when also on it themself); only people on it themself have the remove ×. Below
  the people, "Groups": each group on the project with its count and a remove ×; "Add a group"
  (owners and admins) with a select of the company's groups not on it. Shown when the project has a
  group or the company has one to add; never on a project shared with this company.
- **Filters:** "Group" under More filters on the board and the list (owners and admins: every
  group; a member: their own; an external: none).

### Tasks (CH-010)

- **Menu:** "Tasks" after Slate, with my open tasks as a count badge (section "Navigation item"); the
  company's own owners, admins and members only (never an external).
- **Tasks page** (`/tasks`): Board | List as link tabs (like the Slate tabs, `?view=`); a filter row
  (Person: Me by default, Everyone, or a person; Project; Group when the company has one; "Overdue
  only"); three tiles (Open, Overdue in danger when above 0, Done this week). Everything is in the
  address, the open task too (`?task=`).
- **Board:** four fixed columns (To do, In progress, Review, Done), each with its count, the
  collapse arrow (see "Collapsible columns") and a dashed "+ Add a task" button at its top (CH-011 X2:
  it opens the task dialog with that column's status; the task is made only on Save). A card
  (CH-011 X1): the whole card opens the task (its title is the one focusable button); priority dot,
  title, due label (overdue in danger, today in warning), project, the people (up to three avatars,
  then "+n"; one who lost the project is marked, "No longer has access" in danger), comment count.
  No ⋯ menu. Moving: drag on desktop, the keyboard (Space, ← →, Space or Enter, Escape; each step
  announced; the "Space to pick up" hint shows on keyboard focus only, never after a click or a tap),
  or the dialog's status buttons (the way on a phone). On phones one column at a time with a status
  strip of pills that jumps to a column.
- **List:** the table (Task, Assignees, Project, Due, Priority, Status pill).
- **Detail:** a large dialog (a full screen on phones): status buttons, the fields for those who may
  edit (title, assignees as a checklist of whom the task can be given to, project, due date,
  priority, description) or the facts for the others, comments (the project comments pattern),
  Delete (confirmed) in the footer. A new task (CH-011 X2) opens the same dialog titled "New task",
  its status preset, with "Create task" in the footer.
- **Project page:** a Tasks tab at the end, the project's tasks as the list with an "+ Add a task"
  button (the dialog, the project preset, assigned to me, To do); never on a project shared with this
  company.
- **Home:** "Due this week" under the greeting: my open tasks due within seven days, overdue first,
  at most eight, "See all" to Tasks.
- **My profile:** a "Time zone" card: the select of IANA zones, saved at once; while none is set, a
  note says UTC is used. An empty zone is filled from the browser once, on sign-in.

### Calendar (CH-010 Part B)

- **Menu:** "Calendar" after Tasks; the company's own owners, admins and members only.
- **Page** (`/calendar`): "+ New event" (primary) in the header; Month | Week | Day as link tabs
  (`?view=`); ‹ Today › and the period's title; "Show" (All I can see, Mine, or a project; `?filter=`)
  and "Task due dates" (the tasks layer, remembered on this device); the type legend. Everything in
  the address (`?day=`, `?event=`).
- **Event types (P10):** six colour tokens built from the status tones: Meeting (info), Shoot
  (success), Deadline (danger), Delivery (violet, `--suggested`; CH-011 X5: it was the accent red,
  beside Deadline's red), Callback (warning), Other (neutral): `--event-<type>` and
  `--event-<type>-glow`. Every two coloured tones at least 30° of hue apart (tokens.spec.ts). No
  other new colour.
- **Event chip:** the type's colour as the 3px start border and its tint as the fill; the start time
  (timed) and the title on one line, ellipsis; its spoken name starts with that visible text and adds
  the type and project. Draggable when the person may change it.
- **Month grid:** six weeks, Monday first; the day number is a button that adds an event that day
  (today in a red pill), and since CH-011 X4 a click anywhere in the day cell does the same (a chip
  in it still opens its event); a new event from Month is a one-hour timed event (the next full hour
  today, otherwise 10:00), with "All day" a tick box. At most three chips, then "+ n more" (the day
  view); days outside the month on the canvas. Drop a chip on a day to move it there.
- **Week and day:** a column per day; the all-day row on top (with the tasks layer's due dates);
  24 hours in the person's time zone, each hour a button that adds an event there; timed events by
  their start and length, side by side when they overlap; a red line at the current time; opens at
  08:00. Drop a chip in a column to move it to that time (15 minutes), keeping its length.
- **Task due date (the layer):** a dashed chip with a check mark, in danger when overdue; it opens
  the task.
- **Event dialog:** a large dialog (full screen on phones): title, type, project ("Personal (only me
  and invitees)" by default), All day, the days or the start and end (date and time, the person's
  zone named under them), invitees as a checklist with whom they can be; Delete (confirmed) in the
  footer. Those who may not change it read it as facts.
- **Phone:** no view tabs; the month as an agenda (only days with something, each day's heading,
  today marked); "+ New event" in the header.
- Headings that name a day or month capitalise their first letter only (not every word).
- **Subscribe** (Part C): a secondary button before "+ New event" (its icon only on a phone, named for
  screen readers). Its dialog: what it is; "The link includes" (Events only / Events and my task due
  dates, radio buttons); once made, the address in a read-only field with Copy; the notes (how to add
  it, Google's slow refresh, the risk line in the warning tone); footer: Turn off (danger), Replace
  link (confirmed), or "Make my link" (primary) before there is one. While the company has links off,
  a notice instead and nothing to make.
- **Settings → Company:** a "Calendar" card with "Allow calendar subscribe links" (a checkbox, saved
  at once) and its hint.

### Collapsible columns (CH-011 X7)

- On the Slate board and the Tasks board every column can be collapsed by its arrow in the header
  (ChevronsLeft; "Collapse" / "Expand" as its tooltip, the column named for screen readers,
  `aria-expanded`; reached by Tab). Collapsed, the column is a narrow strip (`--board-col-collapsed-w`,
  48px) with its name written vertically and its count.
- Remembered per person in this browser (`prodmee.board.<tasks|slate>.collapsed.<user>`); if the
  browser refuses storage the choice holds until the page is left. The Slate board's Archived column
  is collapsed by default (as before), its arrow the same control.
- A card can still be dropped on a collapsed column.

### Production type and partners on cards (CH-009 F11, CH-011 X9)

- The card's and the list row's tag is the production type ("Coprod", "Service"; nothing for
  Proprietary). When a partner company is actively on the project, a second mark follows it: a small
  partner icon (Handshake, text-secondary), its title and accessible name "Co-produced with <names>".
  Only the project's own company sees it; a partner sees the owner's name, as before.

### Greenlight button (CH-007 F6, CH-011 X6, X8)

- On the project page the greenlight pill-button is as tall as Edit and Archive: the control height
  on desktop (in the header tools), the small control height on phones (in the header card, where the
  top bar's icon tools are small). On cards and the list it stays a pill.
- "Start greenlight" asks first ("Start the greenlight process for <project>?", Start / Cancel).
- On the pipeline page an owner or admin sees "Cancel greenlight" (danger, its icon only on phones)
  while the process is at Submission with nothing entered; it is confirmed, then the project page
  opens. The button is not shown once anything is entered.

### Production type (CH-009 F11)

- **Details card:** "Production type" under Budget (the company and its partners; never an
  external, never a public page).
- **Forms:** a select in New project and Edit (Proprietary by default); not shown to a partner.
- **Filter:** "Prod type" under More filters (Any type, Proprietary, Co-production, Service). It
  replaces the co-production filter; an old `coprod=yes|no` address is read as Co-production or
  Proprietary.
- **Invite a partner:** on a Proprietary project, a checkbox "Also set production type to
  Co-production", ticked by default.

### Client showcase

A client's showcase page (`/s/:token`, outside the shell, no token, no X-Company; CH-003, not in the
prototype, added at Pedram's request) shows its projects in one of two views, chosen with a
two-button switch on the showcase title's row, at the right (it wraps under the title on phones):
**Carousel** (the default) and **Show all** (the grid, as before). The choice is kept in the address
(`?view=all`), replaced, not pushed; so is the centred project (`?project=<id>`), so Back from a
project's page and a reload open the carousel on it (an unknown id opens the first). The company
bar, "Shared by", the title, the note, the footer and the loading, unavailable, busy and error
states are the same in both.

- **The card** (landscape, Pedram's look 2026-11-26): 420 wide on desktop (`--carousel-card-max`),
  the system's card with the 2px accent line. On top, a 16:9 photo across the card's full width
  (`--carousel-photo`): the cover's **hero** image (the large, uncropped variant), filling the
  frame (cover, centred, no bars); no cover, the neutral fill in the same 16:9 area. Under it, as
  on the grid's card: format · genre, title, tagline or else logline. It opens the same project
  page.
- **The height rule:** the card's width follows the window's height, keeping its proportions:
  `clamp(300, (100vh − 230) × 0.84, 420)` (`--carousel-card-w`). At 1280 by 720 the title, the
  whole centre card, the small cards and "n of m" are on screen without scrolling; from about 760
  tall (so at 1440 by 900 and larger) the card is full size. The space between the intro and the
  stage is small (`--carousel-pad`).
- **The stage** (our own Vue and CSS 3D; no WebGL, no canvas, no dependency): the centre card
  faces the viewer. The cards one to a side stand aside, set back and turned about 40°, dimmed by
  a dark layer at about 30% (`--carousel-dim-1`); two to a side, further back, turned about 55°,
  dimmed at about 55% (`--carousel-dim-2`). Every card shown is opaque (never see-through): a
  nearer card covers a further one (z-index order, no shared 3D space). At 1440 wide the centre
  card and one neighbour each side are clearly visible; the cards two to a side only peek in at
  the edges. Further cards are not shown and not focusable (`inert`). No loop: it stops at the
  first and the last project; a project is never repeated. No automatic movement.
- **Moving:** drag or swipe sideways; the round Previous and Next buttons (disabled at the ends);
  the left and right arrow keys while focus is inside the carousel; a click on a side card brings
  it to the centre. A click on the centre card opens the project. A drag never counts as a click.
- **Only the centre card is a card for the keyboard and screen readers.** A side card is a dimmed
  preview (`aria-hidden`, out of the tab order; a click centres it). The buttons and the small
  cards name and reach every project.
- **Approved exception: contrast inside the side cards** (Claude's ruling on CH-003 Q1, A,
  2026-11-26). A side card's text is below AA because the card is dimmed; that is allowed there
  only, because the same text is at full contrast on the centre card and in Show all. The
  automated accessibility check (`expectAccessibleCarousel`) tolerates colour contrast inside the
  ±1 and ±2 side cards and nowhere else; every other rule must pass.
- **The small cards:** under the stage, centred, one per project (its cover or the neutral fill),
  16:9 at 78 by 44 (`--carousel-thumb-w`, `--carousel-thumb-h`); the centred one has the accent
  border and `aria-current`; a click centres its project. Beside them "3 of 8" and the centred
  title, in a polite live region. When they do not fit, the row scrolls sideways with the shared
  edge fade (`edgeFade.ts`) and keeps the current one in view.
- **The glow:** under the centre card, a blurred, enlarged copy of its cover at low opacity (CSS
  only); no cover, the accent-subtle fill. It cross-fades when the centre changes.
- **One project:** one centred card; no arrows, no small cards, no switch. Two or three: as above.
- **Phone** (760 and below): the centre card nearly full width (`--carousel-card-w-phone`) with
  its 16:9 photo on top, the neighbours peeking at the edges, the round buttons under the stage's
  corners, the small cards below. The page never scrolls sideways.
- **Motion:** the turn takes at most 480ms (section 8, the one exception); none under reduced
  motion.
- Per-card values (the cover, the drag offset) go through `--pm-…` custom properties set from
  script; every other value is a token.

### Content (P4 run 1)

Nothing of the Slate door moves; the Content door is new.

- **The Content door** (prototype N5082–5104): for a person with the writer persona. In it the
  sidebar's head is Prodmee's own logo (no company cobrand, no company switcher, no "Powered by");
  the nav is My content and My profile. The door switch (dashed, at the bottom of the sidebar) shows
  only with two doors and opens the other door's home (Content: My content; Slate: Home); the page
  you are on counts as a door (Become a writer offers the way back to the Slate). Sícala is not in the
  Content door in run 1 (run 3).
- **Stage meter** (`StageMeter.vue`; N4691–4697): a thin bar filled to the stage's percent (12, 26,
  44, 58, 72, 85, 100) with the percent beside it; compact on cards (the stage's name under it). The
  fill width goes through `--pm-fill`. Named for screen readers as "<stage> · n% complete".
- **Story card** (`StoryCard.vue`; My content N5130–5154, Discover N4853–4899): the card style; the
  status pill (Draft neutral, Available success, In negotiation warning, Optioned info, Withdrawn
  neutral; "Withdrawn by Prodmee" danger), format and genre as the project card's label row, the
  title, the logline (three lines at most), the meter; on Discover the pen name. The whole card opens
  the story.
- **Materials row** (`StoryMaterials.vue`, the producer's story page): name, kind, type and size or
  pages; the writer's rows add the Public/Gated switch, move up and down, remove (confirmed), and the
  upload's progress and state (processing, ready, refused with its reason). For a producer an
  unlocked row has Open (a new tab, the 60-second link) and Download; a gated row shows a lock icon
  and "Gated: the writer shares it on request", no button (asking is run 2).
- **Discover** (`/content`): the search box (debounced), then the filters (format, genre, status,
  stage, language) in one wrapping row, the card grid, "Load more". Empty and no-results states
  with the empty-state pattern.
- **Sign-up** (`/signup`): the sign-in page's centred layout and steps; the same "Staging" notice
  when the fixed code is on.
- Phone: every Content screen at phone width; dialogs full screen; the grid one column.

### Content: access and deals (P4 run 2)

Nothing existing moves except W1–W3 (section 12).

- **Producer's Content page**: two tabs, Discover and My offers (`?tab=offers`); the "Content" menu
  item carries a badge (offers waiting for the company). Discover's filters use the board's
  `FilterBar` (Clear, "N shown") and live in the address (W1, W2).
- **Producer's story page**: "Back to Content" (to Discover, the search and filters kept); a
  material row is Public, Unlocked, Requested, or has **Request access** (a small dialog with the
  confidentiality note to tick); the under-option note (`LockNote`); the footer's Make an offer
  (owners and admins), View your offer or Open deal; a member sees a one-line hint instead; on your
  own story, a one-line note.
- **Make an offer** (`MakeOfferDialog`, full screen on phones): six deal-type cards (label and
  description), Exclusive, Window (1–36 months), the terms rows (`TermsEditor`: label and value,
  "+ Add term", at least one), the message, the banner "Signature and payment happen outside Prodmee."
- **Deal room** (`/content/offers/:id`) and **offer room** (`/write/offers/:id`): a summary card
  (`DealSummary`), the thread (`DealThread`: each message's side, author, time, terms as label and
  value rows, note; Prodmee's pause and resume notes muted with their reason), the banners (exclusive,
  paused with its reason, accepted with Open project), and the buttons of whoever's turn it is
  (`AnswerForm` for a counter or a revision, prefilled from the other side's last terms). Back to My
  offers / Back to Offers.
- **Writer**: the Offers item (badge) between My content and My profile; the offers list
  (`OfferList`: needs your reply first, highlighted); the story page's "Back to My content", Access
  requests (`AccessRequests`: company, requester, when, the note ticked, status; Grant, Decline,
  Revoke, each confirmed), "n companies interested", the story's offers. My content cards show the
  interest count.
- **Status pills** (`status.ts`): an offer as its company sees it (Awaiting writer, info; Counter
  received, warning; Deal active, success; Withdrawn and Declined, neutral; Paused, warning) and as
  the writer sees it (Needs your reply, warning; Awaiting producer, info; Accepted, success; the same
  three closed ones); an access request (pending warning, granted success, declined and revoked
  neutral); a material the company asked for, Requested (warning).
- **Admin** (W3): the console's six sections are menu items under an "Admin" heading, for platform
  admins (desktop sidebar and the phone's drawer); the console pages have no tab row.

### Content lists and Sícala in the Content door (P4 run 3)

Nothing existing moves except the run 2 walk's V1 and V2 (section 12).

- **Admin → Content lists** (`/admin/content-lists`, the seventh Admin item, after Stories): an
  intro line, then one card per list (Formats, Genres) with "Add" in its head and a table: English
  name, Spanish name, status chips (Offered or Hidden; In use; Added), and the row's actions (move
  up and down as icon buttons named for the option, Rename, Hide or Show). Add and Rename open one
  small dialog with both names (60 characters each); a refusal shows in the dialog. Every change
  asks for a fresh second-factor code, as the other console actions do.
- **Formats and genres** everywhere a writer or a producer sees them (the story editor, Discover's
  filters, the story line "Format · Genre · Language", cards) are the content lists' names in the
  person's language; the editor offers the visible options plus the story's own current one;
  Discover's filters show the visible options plus those a published story still uses.
- **Sícala in the Content door**: the same launcher and panel as in the Slate, on the writer's
  pages (My content, a story, Offers, an offer), for anyone with the writer persona. Its own
  conversations (the Slate's are not listed there, nor these in the Slate); no paperclip (documents
  are a company's). Its cards are the Slate's proposal cards (old → new for a story's text; Public
  → Gated for a material). "Open" on an offer with a counter suggestion opens the offer room with
  the counter form filled (a term and a message); the writer reviews and sends it.
- **Sícala in the company door** gains the producer's content tools (search, open a story, request
  access, make an offer); its cards use the same layout, an offer's terms as "Term · <label>" rows.

### Walk fixes after P4 run 3 (Z1–Z5, Pedram 2026-12-08)

- **Expandable nav item (Z1, `NavGroup.vue`).** A nav item with sub-items: the same size and style as
  any item (44 high, its 20px icon, the label in secondary text) with a chevron at the end (pointing
  right when closed, down when open). A button with `aria-expanded` and `aria-controls`; Enter and
  Space open and close it. Its sub-items are the usual items, indented by `--sp-6`. It opens by itself
  on any page of its sub-items (the sub-item highlighted as usual, also on its detail pages); the
  person's open or closed choice is remembered in this browser (`localStorage`, `prodmee.nav.<id>.open`;
  a refused storage only forgets it). Used for **Admin** (the shield; its seven sections), in the
  sidebar and the phone drawer alike. The nav items' styles live in `shared/layout/nav.css`, shared by
  NavMenu and NavGroup.
- **A new story's materials (Z2).** The Submit content page shows the materials box with its upload
  from the start (the prototype's submit form). Choosing a file on a new story saves it as a draft
  first: a title is enough; without one the title field shows "Add a title to save the draft before
  adding materials." and takes focus, and nothing uploads. Once saved, the page is the story's edit
  page and the file uploads.
- **Access to gated materials (Z3).** The request covers every gated material of a story (P4 = A), so
  the producer's story page has one button under the materials list, "Request access to gated
  materials" (secondary, small, the lock), or the Requested badge once asked. A locked row shows its
  Gated badge only. The dialog says the request covers every gated material.
- **The writer's Sícala (Z5).** In the Content door the empty state suggests the writer's questions
  ("What offers do I have?", "Which of my stories are published?", "Tighten my logline") and the
  subtitle is "AI · Stories · Offers · Ask". The company's suggestions never show there.

## 12. Approved moves

Moves of content that Pedram has approved. Anything not listed here stays where it is today.

| Date | Move |
| --- | --- |
| 2026-11-24 | The project page's sections go behind tabs (section 11). Checklist, links and comments are on the Overview tab |
| 2026-11-24 | The shared-project panel ("Shared by …", Leave co-production) goes on the People and partners tab (CH-001) |
| 2026-11-24 | On the Projects list, the Stage filter moves under "More filters" (CH-001 part 4, Pedram: A, by his P2-05 rule: with the 280 sidebar and 32 padding it no longer fits one line at 1280 px in Spanish). The list's bar is then the Board's |
| 2026-11-25 | The production checklist becomes an accordion (Pedram's look W3, a shortening he approved): each phase is a row with its name, its count and a chevron that opens its items; the phase of the project's stage opens at first (idea and packaging open Development, delivered opens Delivery), the others are closed. Every item is still there, one click away; ticking, permissions and the total are unchanged. The title is the H4 title with the total as a caption |
| 2026-11-25 | On phones, the project page's Edit and Archive buttons show their icon only, as Back and Share already do (TD-073, Pedram: A), so no action covers the bell. Each keeps its name for screen readers and as its tooltip |
| 2026-11-26 | The client showcase opens as a carousel; 'Show all' shows every project at once, as before (CH-003, section 11 "Client showcase") |
| 2026-11-30 | CH-007 F4: the navigation items Board, Projects and Greenlight become one item, Slate; their pages carry the tabs Board, List, Greenlight at the top (each at its own address). Nothing on the three pages moved |
| 2026-11-30 | CH-007 F2: archived projects get the board's ninth column, Archived (collapsed to its count; expanded, its cards). The List keeps its Archived filter |
| 2026-11-30 | CH-007 F6: the project page's Greenlight tab moves out: a button in the header tools ("Start greenlight", or the status pill) opens the pipeline on its own page, the same content in the same order |
| 2026-11-30 | CH-007 F7: while a company's Sícala costs are hidden (the default), its money amounts are not shown: the usage page's amounts become percentages, Recent activity's Cost column and the price note are not shown, the monthly budget field is not shown, the estimate notes give a percentage of the allowance. Pedram's ruling: the amounts are hidden on purpose |
| 2026-11-30 | CH-007 F9: Sícala's panel floats over the page on desktop instead of the page narrowing beside it |
| 2026-11-30 | CH-007 F6 (found by the e2e and the screenshots, after TD-073's rule): on phones the Greenlight button is not in the top bar but in the project's header card, whole, beside the stage pill ("Start greenlight" in words, size small, or the status pill). As a fifth top-bar tool it first squeezed the status pill to nothing; made an icon, it then squeezed the page title to one letter (seen in the gate board's screenshots, fixed in `211cf5d`). Desktop keeps it in the header tools after Back. The pipeline page's Back to list and Open project are icons only on phones too (it is now every company person's page, and two labelled buttons pushed the phone's page sideways). For Pedram's walk |
| 2026-11-30 | CH-009 F11d: the card's and the list row's tag no longer means "shared with a partner company": it shows the production type the company chose, "Coprod" (Co-production) or "Service", and nothing for Proprietary. A project shared with a partner but still Proprietary loses its "Coprod" tag until its type is set (the invite offers it; `projects:production-type` sets the ones shared today). The project page header's "Coprod" chip, beside the partners' names, is unchanged |
| 2026-11-30 | CH-009 F11c: the co-production filter ("Co-prod: all / Co-production / In-house only") is replaced by "Prod type" (Proprietary, Co-production, Service); old links keep working |
| 2026-11-30 | CH-009 F10: a greenlight status outside the pipeline page reads "Greenlight · <status>" with the gavel (the project page's button, board and list cards); the visually hidden "Greenlight status:" prefix on cards is replaced by the visible text |
| 2026-12-06 | CH-011 X1 (Pedram's ruling): the task card's ⋯ menu is removed; the whole card opens the task; status changes by drag, the keyboard or the dialog. The keyboard hint shows on keyboard focus only |
| 2026-12-06 | CH-011 X2: the Tasks board's and the project Tasks tab's inline quick-add inputs become "+ Add a task" buttons that open the task dialog (the column's status preset) |
| 2026-12-06 | CH-011 X7: a column on the Slate board and the Tasks board can be collapsed by the person to a narrow strip (name and count); nothing is collapsed by default except Archived, as before. Archived's "Expand"/"Collapse" button becomes the same arrow |
| 2026-12-06 | CH-011 X9: the card's and the list row's tag keeps the production type; a partner icon is added beside it, named by the partners |
| 2026-12-06 | CH-011 X5: Delivery's colour moves from the accent red to the violet tone; the legend and the events follow |
| 2026-12-06 | CH-011 X4: a click anywhere in a Month day cell adds an event (the day number did before); the new event is timed (one hour) with All day a tick box |
| 2026-12-06 | CH-011 X8: the pipeline page's header gains "Cancel greenlight" (owners and admins, nothing entered yet); "Start greenlight" asks first |
| 2026-12-07 | P4 run 2 W3 (Pedram's run 1 walk): the admin console's tab row (Companies, Users, Usage, Flags, Activity, Stories) is removed; the six sections become items in the left menu under an "Admin" heading, shown to platform admins only (the phone's menu drawer the same). Each keeps its address; `/admin` still opens Companies; the second-factor step guards every section however it is reached. Nothing a section shows is removed or changed |
| 2026-12-07 | P4 run 2 W1, W2 (Pedram's run 1 walk): the writer's and the producer's story pages gain a back button where the project page has "Back to board" ("Back to My content"; "Back to Content", to Discover with the search and filters kept); Discover gains Clear and "N shown" beside its filters, as the Slate board has. Nothing existing moved |
| 2026-12-07 | P4 run 3 V1 (Pedram's run 2 walk): the writer's Grant (an access request) and Accept (an offer) become Success (green); Decline, Revoke and Withdraw keep their variants. Nothing moves |
| 2026-12-07 | P4 run 3 V2 (Pedram's run 2 walk): in the offer form, Exclusive and Window (months) sit side by side on desktop (two equal columns, labels and controls top-aligned, the Window hint below its field); on a phone they stack as before. The Counter and Revise forms (`AnswerForm`) were checked: their term rows already align |
| 2026-12-07 | P4 run 3 V4 (Pedram, "Content lists"): the Admin menu gains Content lists after Stories (seven items). Nothing existing moved |
| 2026-12-07 | P4 run 3 (P12, Q6): Sícala's launcher shows on the writer's Content pages too, with the writer's own Sícala. Nothing existing moved |
| 2026-12-08 | P4 walk fixes Z1 (Pedram): the Admin heading becomes one nav item, Admin, that expands and collapses its seven sections as indented sub-items (opens by itself on an admin page; the choice remembered). The sections and their order are unchanged |
| 2026-12-08 | P4 walk fixes Z2 (Pedram): the materials box shows on a new story from the start, in place of the "Save the draft first" note |
| 2026-12-08 | P4 walk fixes Z3 (Pedram): the producer's per-row "Request access" buttons become one "Request access to gated materials" under the materials list; each locked row shows its Gated badge |
| 2026-12-01 | CH-010 Part C (P8 = A): the Calendar page's header gains Subscribe; Settings → Company gains a Calendar card at its end. Nothing existing moved |
| 2026-12-01 | CH-010 Part B (P7 = A): the menu gains Calendar after Tasks. Nothing existing moved |
| 2026-12-01 | CH-010 (plan P7 = A): the menu gains Tasks, after Slate, with a count badge; the project page gains a Tasks tab at the end; Home gains "Due this week" under the greeting; My profile gains a Time zone card under the profile. Nothing existing moved |
| 2026-11-30 | CH-008: the Team page gains a Groups section between the members and the invitations, and group chips on member rows; the People tab gains "via" lines and a Groups block below the people |
| 2026-12-08 | CH-012 (Pedram's rulings H2a, H2b): while `content.enabled` is off for a person's context, the content marketplace is hidden, not moved: no Content nav item, door switch, Become a writer, sign-up link, content notices or Sícala content tools. A person who is only a writer sees one plain centred page (`ContentUnavailablePage`, the sign-in pages' `CenteredPage`): the title "The Content door is not available yet", one line, and Sign out as the one primary button. On again, every one of them is back where it was. In the admin console, a `global_company` flag shows the global switch and, per company, a switch with the hint "Off keeps this company out of Content. On, it follows the whole platform." |

---

## 13. Quick reference

```
Rule:        nothing shown today is removed or hidden
Look:        dark-first, blue-tinted, flat, dense, 1px borders, no card shadows
Accent:      Prodmee red #d23b35, label on it white; as text #e5736e
Surfaces:    canvas #0b0d12, sidebar #11151d, topbar #141922, surface #181e2a, raised #232a39 (blue-tinted, CH-007)
Text:        #ededed / #a0a0a8 / #9399a6
Status:      success #34c77b, info #4c8dff, warning #f5a524, danger #f0506e, neutral #a0a0a8, ai #8b6cff
Font:        Inter 400/500/600/700, body 14/20, page title 28/36 medium
Spacing:     4px unit: 4 8 12 16 20 24 32 40 48 64
Radius:      8 controls, 10 cards and overlays, 999 pills
Controls:    button 40 (sm 32), input 40, nav item 44, checkbox 18, toggle 32x18
Shell:       sidebar 280, top bar 65, content padding 32, right panel 360
Cards:       surface fill, 1px border, radius 10, padding 20, no shadow
Status:      pill = dot + word on a 15 % tint
Primary CTA: one per view
Motion:      150ms state, 200ms overlays, no page transitions
Themes:      dark only for now; light later
A11y:        WCAG 2.1 AA
```

---

## 14. Token map

`web/src/shared/design-system/tokens.css` keeps its token names (the components use them) and takes
the dark values of this document (CH-001, part 2). Tokens not listed here (layer order, motion,
sizes such as the sidebar's width, the top bar's height and the avatars, the Sícala orb, the board's
column widths) are unchanged in part 2, except the control heights; the shell and component parts change the sizes they own.

| Token | Old value | New value | Design-system token |
| --- | --- | --- | --- |
| **Colour: surfaces** | | | |
| `--bg` | `#0b0d12` | `#0b0b0c` → CH-007 `#0b0d12` | bg-canvas |
| `--surface` | `#11151d` | `#151516` → CH-007 `#11151d` | bg-sidebar (the shell; today also the project page's panels, which become bg-surface when restyled) |
| `--card` | `#181e2a` | `#1b1b1d` → CH-007 `#181e2a` | bg-surface (cards, tables, panels) |
| `--card2` | `#232a39` | `#232326` → CH-007 `#232a39` | bg-surface-raised (menus, dialogs, hover rows, today's control fill) |
| `--bg-topbar` | `(new)` | `#18181a` → CH-007 `#141922` | bg-topbar (new; the shell part uses it) |
| `--border` | `#232a39` | `#2e2e33` → CH-007 `#2b3344` | border-default |
| `--border2` | `#2e3645` | `#3a3a40` → CH-007 `#384154` | border-strong |
| `--scrim` | `rgb(5 12 22 / 82%)` | `rgb(11 11 12 / 82%)` → CH-007 `rgb(11 13 18 / 82%)` | none in the system (the overlay backdrop, now neutral) |
| **Colour: accent** | | | |
| `--red` | `#d23b35` | `#d23b35` | accent (unchanged) |
| `--red2` | `#b02f2a` | `#b02f2a` | none in the system (the accent's hover; white on it 6.39:1) |
| `--red-glow` | `rgb(210 59 53 / 10%)` | `rgb(210 59 53 / 8%)` | the applied filter chip's tint (accent at 8 %) |
| `--red-glow2` | `rgb(210 59 53 / 18%)` | `#3a1917` | accent-subtle (active nav item, selected row) |
| `--red-line` | `rgb(210 59 53 / 30%)` | `#d23b35` | the accent as a border (active nav item, applied chip) |
| `--red-text` | `#de706c` | `#e5736e` | accent-text |
| `--on-red` | `#fff` | `#fff` | text-on-accent |
| **Colour: text** | | | |
| `--white` | `#fff` | `#fff` | text-inverse |
| `--text` | `#eff2f7` | `#ededed` | text-primary |
| `--text2` | `#9aa5b8` | `#a0a0a8` | text-secondary |
| `--text3` | `#8a919e` | `#8a8a92` → CH-007 `#9399a6` | text-tertiary |
| **Colour: status** | | | |
| `--ok` | `#4dcc88` | `#34c77b` | status-success (fill, dot and text) |
| `--ok-glow` | `rgb(77 204 136 / 14%)` | `rgb(52 199 123 / 15%)` | status-success at 15 % (pill tint) |
| `--ok-line` | `rgb(77 204 136 / 40%)` | `#34c77b` | status-success as a border (banner) |
| `--info` | `#5599dd` | `#4c8dff` | status-info |
| `--info-text` | `#7fb3e8` | `#70a4ff` | status-info-text |
| `--info-glow` | `rgb(85 153 221 / 16%)` | `rgb(76 141 255 / 15%)` | status-info at 15 % |
| `--info-line` | `rgb(85 153 221 / 42%)` | `#4c8dff` | status-info as a border |
| `--warn` | `#d98a44` | `#f5a524` | status-warning (fill and text) |
| `--warn-glow` | `rgb(217 138 68 / 16%)` | `rgb(245 165 36 / 15%)` | status-warning at 15 % |
| `--warn-line` | `rgb(217 138 68 / 42%)` | `#f5a524` | status-warning as a border |
| `--danger` | `#e0524f` | `#f0506e` | status-danger |
| `--danger-text` | `#ec7a77` | `#f3738b` → CH-007 `#f5809a` | status-danger-text |
| `--danger-glow` | `rgb(224 82 79 / 14%)` | `rgb(240 80 110 / 15%)` | status-danger at 15 % |
| `--suggested` | `#8b5cf6` | `#8b6cff` | status-ai (machine-generated content) |
| `--suggested-text` | `#a78bfa` | `#a289ff` → CH-007 `#aa94ff` | status-ai-text |
| `--suggested-glow` | `rgb(139 92 246 / 28%)` | `rgb(139 108 255 / 28%)` | status-ai, the suggested field's glow |
| `--status-neutral` | `(new)` | `#a0a0a8` → CH-007 `#a6abb6` | status-neutral (fill, dot and text) |
| `--status-neutral-glow` | `(new)` | `rgb(160 160 168 / 15%)` → CH-007 `rgb(166 171 182 / 15%)` | status-neutral at 15 % |
| **Colour: stages (pill dots)** | | | |
| `--stage-idea` | `#6b8299` | `#a0a0a8` | idea = neutral |
| `--stage-development` | `#5599dd` | `#4c8dff` | development = info |
| `--stage-packaging` | `#ccbb44` | `#8b6cff` | packaging = ai violet |
| `--stage-financing` | `#d98a44` | `#f5a524` | financing = warning |
| `--stage-preproduction` | `#8a86e0` | `#f472b6` | pre-production = pink |
| `--stage-production` | `#3fb6c9` | `#3ecf9e` | production = teal |
| `--stage-postproduction` | `#46c0a0` | `#34c77b` | post-production = success |
| `--stage-delivered` | `#5fcf6f` | `#34c77b` | delivered = success |
| **Radius** | | | |
| `--r` | `6px` | `8px` | radius-lg (buttons, inputs, selects, nav items; today also PmCard, 10 when restyled) |
| `--r-sm` | `4px` | `4px` | radius-sm (checkbox) |
| `--r-md` | `8px` | `8px` | radius-lg |
| `--r-lg` | `10px` | `10px` | radius-xl (cards, banners, panels, menus, dialogs) |
| `--r-xl` | `(new)` | `12px` | radius-2xl (large containers, bottom sheets) |
| `--r-pill` | `999px` | `999px` | radius-full |
| **Shadows** | | | |
| `--shadow-pop` | `0 16px 40px -12px rgb(0 0 0 / 70%)` | `0 12px 32px #0000008c` | shadow-overlay (menus, popovers, the Sícala launcher) |
| `--shadow-dialog` | `0 18px 50px rgb(0 0 0 / 45%)` | `0 12px 32px #0000008c` | shadow-overlay (dialogs, the drawer, the Sícala panel) |
| `--shadow-toast` | `0 14px 40px rgb(0 0 0 / 50%)` | `0 12px 32px #0000008c` | shadow-overlay (toasts) |
| `--shadow-btn` | `0 4px 14px rgb(0 0 0 / 35%)` | `none` | no shadow on buttons (unused today) |
| **Type** | | | |
| `--fs-label` | `9px` | `11px` | Overline (uppercase section labels) |
| `--fs-2xs` | `10px` | `10.5px` | Chip |
| `--fs-xs` | `11px` | `12px` | Caption |
| `--fs-sm` | `12px` | `13px` | Body small |
| `--fs-md` | `13px` | `14px` | Body (the body text size) |
| `--fs-input` | `14px` | `14px` | Body (inputs) |
| `--fs-input-phone` | `16px` | `16px` | none: phones keep 16 in inputs, so iOS does not zoom |
| `--fs-lg` | `16px` | `15px` | H4 (panel and group titles; today also the page title) |
| `--fs-xl` | `20px` | `18px` | H3 |
| `--fs-2xl` | `22px` | `22px` | H2 |
| `--fs-h1` | `(new)` | `26px` | H1 |
| `--fs-display` | `(new)` | `28px` | Display (page title, when the header is restyled) |
| `--fw-heavy` | `800` | `700` | the heaviest weight the system uses |
| `--lh-tight` | `1.2` | `1.3` | headings (28/36, 22/28, 18/24) |
| `--lh-body` | `1.5` | `1.43` | Body 14/20 |
| `--ls-label` | `1.5px` | `0.6px` | Overline tracking |
| `--ls-wide` | `2px` | `0.6px` | Overline tracking |
| `--ls-chip` | `(new)` | `0.4px` | Chip tracking |
| **Spacing (the 4px scale, nearest step)** | | | |
| `--sp-1` | `4px` | `4px` | space-1 |
| `--sp-2` | `6px` | `8px` | space-2 (6 is as near 4 as 8; 8 chosen) |
| `--sp-3` | `8px` | `8px` | space-2 |
| `--sp-4` | `11px` | `12px` | space-3 |
| `--sp-5` | `14px` | `16px` | space-4 (14 is as near 12 as 16; 16 chosen) |
| `--sp-6` | `18px` | `20px` | space-5 (18 is as near 16 as 20; 20 chosen, the card padding) |
| `--sp-7` | `24px` | `24px` | space-6 |
| `--sp-8` | `30px` | `32px` | space-8 |
| `--sp-9` | `48px` | `48px` | space-12 |
| `--sp-10` | `90px` | `64px` | space-16 (the largest step) |
| **Sizes** | | | |
| `--control-h` | `40px` | `40px` | button and input height (Md 40) |
| `--control-h-sm` | `30px` | `32px` | button and input height (Sm 32) |

Every text pair is checked for WCAG AA by `web/src/shared/design-system/tokens.spec.ts`: each text
colour on `--bg`, `--surface`, `--card`, `--card2` and `--bg-topbar`, white on the accent and on its
hover, and `--red-text` on `--red-glow2` (the active nav item).
