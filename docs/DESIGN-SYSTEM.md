# Prodmee design system

Status: v1.0 · 2026-11-24 · Owner: Claude (CTO) · Decision-maker: Pedram

The look of every Prodmee screen. Adopted by Pedram on 2026-11-24 from the Catalyst design system, with Prodmee's red as the one accent and Prodmee's logo. Tokens are CSS custom properties in `web/src/shared/design-system/tokens.css`; components are the `Pm*` components. The two reference screens are kept in `docs/design/` (`board.png` and `project-page.png`, added by Pedram); they show layout and style only, and the names, numbers and texts in them are sample content.

**Character:** dark-first, quiet, dense, flat. Near-black neutral surfaces, one red accent (Prodmee red), 1px borders instead of shadows, Inter throughout. Confident, not loud. Productive, not decorative.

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
| `bg-canvas` | `#0b0b0c` | `#f4f4f5` | Page background, input fill |
| `bg-sidebar` | `#151516` | `#fafafa` | Side navigation |
| `bg-topbar` | `#18181a` | `#ffffff` | Top bar |
| `bg-surface` | `#1b1b1d` | `#ffffff` | Cards, tables, panels |
| `bg-surface-raised` | `#232326` | `#f4f4f5` | Menus, dialogs, tooltips, hover rows |
| `border-default` | `#2e2e33` | `#e4e4e7` | Card, input and divider borders |
| `border-strong` | `#3a3a40` | `#d4d4d8` | Emphasised borders, hover on inputs |
| `text-primary` | `#ededed` | `#18181b` | Body and headings |
| `text-secondary` | `#a0a0a8` | `#52525b` | Sublines, labels, table headers |
| `text-tertiary` | `#8a8a92` | `#6b6b74` | Captions, placeholders, timestamps |
| `text-on-accent` | `#ffffff` | `#ffffff` | Label on a red fill |
| `text-inverse` | `#ffffff` | `#ffffff` | Text on strong coloured fills |
| `accent` | `#d23b35` | `#d23b35` | Primary button fill, checked controls |
| `accent-text` | `#e5736e` | `#b3302b` | Accent used as text, icon or border |
| `accent-subtle` | `#3a1917` | `#fbe9e8` | Active nav item, selected row |
| `status-success` | `#34c77b` | `#34c77b` | Fill and dot |
| `status-info` | `#4c8dff` | `#4c8dff` | Fill and dot |
| `status-warning` | `#f5a524` | `#f5a524` | Fill and dot |
| `status-danger` | `#f0506e` | `#f0506e` | Fill and dot |
| `status-neutral` | `#a0a0a8` | `#a0a0a8` | Fill and dot |
| `status-ai` | `#8b6cff` | `#8b6cff` | Fill and dot (machine-generated content) |
| `shadow-overlay` | `0 12px 32px #0000008c` | `0 12px 32px rgba(24,24,27,0.14)` | Menus and dialogs only |

**Status text on its own 15 % tint** (the pill label colour):

| Tone | Dark | Light |
| --- | --- | --- |
| success | `#34c77b` | `#16794a` |
| info | `#70a4ff` | `#2457c5` |
| warning | `#f5a524` | `#9a5b00` |
| danger | `#f3738b` | `#bf2a48` |
| neutral | `#a0a0a8` | `#52525b` |
| ai | `#a289ff` | `#6240d8` |

**Tints:** status pill background = status fill at 15 %. Applied filter chip = accent at 8 %. Warning banner = warning at 10 to 15 % with a 1px warning border.

**Optional tag palette** (for user-defined categories, never for status): `#8b6cff`, `#34c77b`, `#4c8dff`, `#f5a524`, `#3ecf9e`, `#f472b6`.

**Stage colours** (the eight project stages, as a pill: dot, word, 15 % tint): idea = neutral, development = info, packaging = ai violet `#8b6cff`, financing = warning, pre-production = pink `#f472b6`, production = teal `#3ecf9e`, post-production = success, delivered = success. Two stages share a colour, so the word is always shown.

**Brand red and danger.** The accent `#d23b35` and `status-danger` `#f0506e` are close. Red as the accent means the main action or the current item. An error or a destructive action always carries an icon and words as well, never colour alone.

### 2.2 CSS variables

```css
:root,
[data-theme='dark'] {
  --bg-canvas: #0b0b0c;
  --bg-sidebar: #151516;
  --bg-topbar: #18181a;
  --bg-surface: #1b1b1d;
  --bg-surface-raised: #232326;
  --border-default: #2e2e33;
  --border-strong: #3a3a40;
  --text-primary: #ededed;
  --text-secondary: #a0a0a8;
  --text-tertiary: #8a8a92;
  --text-on-accent: #ffffff;
  --text-inverse: #ffffff;
  --accent: #d23b35;
  --accent-text: #e5736e;
  --accent-subtle: #3a1917;
  --status-success: #34c77b;
  --status-info: #4c8dff;
  --status-warning: #f5a524;
  --status-danger: #f0506e;
  --status-neutral: #a0a0a8;
  --status-ai: #8b6cff;
  --status-success-text: #34c77b;
  --status-info-text: #70a4ff;
  --status-warning-text: #f5a524;
  --status-danger-text: #f3738b;
  --status-neutral-text: #a0a0a8;
  --status-ai-text: #a289ff;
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
| Dialog | 640 default, 880 wide |
| Side drawer | 480 detail, 640 editing |

**Responsive:** sidebar collapses to a drawer on narrow widths. Below tablet width the primary navigation moves to bottom tabs (5 items at most, the rest under "More"). Card grids drop to 3, 2, then 1 column. The right panel stacks under the main column.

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

### Top bar

Search (360 wide) on the left. Notification bell with a red count badge and the avatar menu on the right. Theme toggle and sign-out live in the avatar menu.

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

Nothing longer than 250ms. Motion is functional only. Respect `prefers-reduced-motion`.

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

The Prodmee logo (`web/src/assets/prodmee-mark.png`, white wordmark on the red mark) sits at the top of the sidebar, 150 wide. "Powered by Prodmee" stays where it is today. A company's own name and role stay in the company switcher under the logo.

### Project card (board, lists)

A card in the system's card style with a 2px accent line on top. From top to bottom, and nothing of today's card is dropped:

1. **Cover**, the wide image as today (16:7), flush to the card's edges. No cover: no image row.
2. **Label row:** a 6px accent dot, format and genre in `accent-text` (Caption strong), the "Coprod" chip when it is a co-production, and at the far right a round 28px button on `accent-subtle` that opens the move menu.
3. **Owner company's name** (Caption) on a project another company shares with you.
4. **Title** (15 / 20, 600), a link to the project.
5. **Hook**, the tagline or logline, Caption, two lines at most.
6. **Inset strip** (`bg-surface-raised`, radius 8, padding 8 × 10): the people stack with "+N" on the left, the budget band on the right.
7. **Progress:** a 4px bar in the accent with its percentage, when anything is ticked.

Keyboard hint, drag and the move menu behave as today.

### Board

Page header (Display title, a caption line with the count, "New project" as the one primary button). Filter row: search, format, genre, People, More filters, Clear, "N shown"; an applied filter uses the applied-chip style. Eight columns, each headed by its stage pill and count; the board scrolls sideways.

### Project page

The detail-page pattern, with tabs (approved by Pedram, 2026-11-24):

- **Action row:** Back to board, Auto-fill from documents, Edit, Archive (or Restore), and "Share with client" as the one primary button; each shown to the same people as today.
- **Header card:** the cover as a large image with the format, genre and co-production line, the title (Display) and the stage pill on it; under it the eight-stage bar, the current stage marked in the accent.
- **Tabs** (underline style, counts where a list has items): Overview, People and partners, Documents, Budget, Talent, Pre-production, Production, Post-production, Delivery, Distribution. A tab is shown only to those who see that section today.
- **Overview:** main column with the hook (tagline and logline), Concept, Why now, References, Cast and participants, Packaging, Internal notes (marked Internal), Comments with the comment box; a 360 right panel with Details, Production checklist and Links.

## 12. Approved moves

Moves of content that Pedram has approved. Anything not listed here stays where it is today.

| Date | Move |
| --- | --- |
| 2026-11-24 | The project page's sections go behind tabs (section 11). Checklist, links and comments are on the Overview tab |

---

## 13. Quick reference

```
Rule:        nothing shown today is removed or hidden
Look:        dark-first, flat, dense, 1px borders, no card shadows
Accent:      Prodmee red #d23b35, label on it white; as text #e5736e
Surfaces:    canvas #0b0b0c, sidebar #151516, topbar #18181a, surface #1b1b1d, raised #232326
Text:        #ededed / #a0a0a8 / #8a8a92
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
