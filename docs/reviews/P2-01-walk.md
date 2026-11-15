# P2-01 walk

Status: **Re-walk passed (Pedram, 2026-11-15)** · 2026-11-15 · Walked by: Pedram · Recorded by:
Claude Code · Branch `chunk/p2-01-projects`. Walk at `4ee1005`: W1–W22 all exercised and working,
eight findings (F1–F8), fixed in `664f687` (`P2-01: walk fixes`). Gate board at `664f687`:
`P2-01-gate-board-walk.txt`, 19 of 19 commands exit 0 (API 731 tests, web 183, e2e 26 passed and 4
skipped by design on the production build and the dev server). Screenshots 40–47 refreshed, 48
added (the board at 1280 px). Re-walk of F1–F8 by Pedram: **passed** (F8 seen with
`pedram+2@defraged.com`'s account disabled again).

PROD-DATA RISK: NONE. Local stack only: Pedram's dev database, the dev server, Horizon and Mailpit.
While diagnosing why a sign-in code did not arrive (it led to F8), Claude Code only **read** the dev
database (`users`, `company_user`, `companies`, `account_activity`) and the API's log. Nothing was
written.

## Live-ai

Run by Pedram at `4ee1005`: `--group=live-ai` **5 passed (45 assertions), 19 calls, US$0.00195**,
including "a project look-up (P2-01, D8, C5)".

## Findings at `4ee1005`

| # | Finding | Kind | Fix |
|---|---|---|---|
| F1 | The board should use the content area's full width: columns share it with a minimum width, all eight visible on a wide screen, sideways scrolling only when they do not fit | Pedram's decision | Route meta `fill` drops the page's max-width; columns are `flex: 1` with a minimum of 190 px (`--board-col-min`), 8 px apart, so at 1920 px (sidebar 248 px, gutters 48 px) eight fit with no scroll. On phones they keep 240 px and scroll sideways |
| F2 | The board fills the viewport height; columns stretch to the bottom; a sideways scrollbar sits at the bottom of the viewport; a long column scrolls inside itself under its header; the page does not scroll | Pedram's decision | With `fill`, the main column is exactly the viewport's height (`100dvh`), the content area has no bottom padding and does not scroll; the board takes the rest of the height; each column's cards are in their own scrolling area (`column-body-*`) below a fixed header |
| F3 | The filter row's search box and selects have one height; select widths fit their content (the origin select was the widest) | Defect (layout) | Every control at the inputs' height (`--control-h`); selects as wide as their content. The origin select was wide because its options were the form's long labels ("External (brought by a collaborator)"); the filter now has short ones (Internal / External, Interno / Externo) |
| F4 | A project page highlights nothing in the sidebar | Defect | "Projects" is highlighted (and `aria-current="page"`) on `/projects`, a project's page and its edit page, however the person arrived. The routes are flat, so the router's own active class did not cover them |
| F5 | "← Slate" should be a proper button, labelled by where it returns | Pedram's decision | A design-system button with a chevron icon: "Back to board" / "Volver al tablero" or "Back to projects" / "Volver a proyectos", returning to the board or the list the person came from, **with its filters**; the board on a direct load. On a phone it is icon-only, the label being its accessible name (a long label in the header made the phone page scroll sideways; caught by e2e) |
| F6 | The project page's "Format" section listed the genre ("REALITY · WAR", then "FORMAT • War") | **Defect** | The section is now "Details" / "Detalles", a labelled list: Format, Genre, Language, Episodes / runtime, Territory, each under its own name (`detail-*`). The prototype's own "Format" list started with the genre (2490–2529). Checked elsewhere: the list has separate Format and Genre columns; the edit form labels each; the card's small line is always "format · genre" in that order (the prototype's `.fmt` line) |
| F7 | Moving a card by keyboard has no on-screen hint | Defect (accessibility) | A focused card shows the keys under it: "Space to pick up · then ← → to choose a stage · Space to drop · Esc to cancel", and while picked up "← → choose a stage · Space drops here · Esc cancels" (EN and ES). Not shown when the focus came from pressing the card with a pointer. Screen readers keep the same instructions through `aria-describedby` (the visible hint is `aria-hidden`, so it is not read twice) |
| F8 | **Phase 1 behaviour found in this walk.** The Team page showed a member as "Active" when Prodmee had disabled their **account** from the console, so the owner saw no reason why they could not sign in | Ruling (Claude and Pedram): the company sees it | "Account disabled" / "Cuenta desactivada" next to the membership status: a marker only, no reason, no action; the membership status is unchanged. The member list API gains `accountDisabled` (the account's state only), for those who may list members (owners, admins, members; never externals). Sícala's `list_team_members` returns the same field. `tenancy.md` and `pii-map.md` updated |

## How F8 was found

A sign-in code for `pedram+2@defraged.com` never reached Mailpit. The API's log said
`auth.code.ignored {"reason":"disabled"}` (by design no code is sent and the screen looks the same,
so nobody can learn which emails exist). The dev database showed the **account** disabled by
`ops@prodmee.test` on 2026-11-14 at 22:14 (P1-07 console walk; two devices signed out), while its
**membership** in Acme Films was active, which is all the Team page showed.

## Tests added for the fixes

- API: `MembersTest` — `accountDisabled` for owners, admins and members; an external does not get
  the list; a member of another company cannot learn it ("eligible in every way but one").
  `ToolsTest` — `list_team_members` marks the member.
- Web: `MembersPage.spec` — the marker next to an unchanged "Active".
- e2e (`slate.spec.ts`):
  - **the board at 1920, 1440 and 1280 px** with thirty projects in Delivered: the board's bottom
    edge meets the viewport's; the page does not scroll; columns reach the bottom; at 1920 px all
    eight columns are inside the viewport with no sideways scroll; the 30-card column scrolls
    inside itself and its header does not move;
  - at the projects' own widths (1280 desktop, 375 phone): the board meets the viewport's bottom,
    the page does not scroll, and the project page never scrolls sideways;
  - the keyboard hint is visible when a card has focus (desktop);
  - "Projects" is highlighted on a project page; the back button's name from the board and from the
    list; Format and Genre each in their own row.
