# P2-02 walk (half 1: members and externals)

Status: **Walk and re-walk passed (Pedram, 2026-11-15)** · 2026-11-15 · Walked by: Pedram · Recorded by: Claude
Code · Branch `chunk/p2-02-access`, not pushed. Half 2 (co-productions, S7–S13) is not built.

First walk at `8c2e0a7`: W1–W8, W10–W13, W15, W17 and W18 work. W9 was corrected (F2), W14 and W16
led to F3 and DX1. Fixed in `P2-02: walk fixes (half 1)`; the re-walk list is at the end.

PROD-DATA RISK: NONE. Local stack only (Pedram's dev database, the dev server, Horizon and Mailpit).
The two diagnoses (DX1, DX2) only read the dev database (in a read-only Postgres session) and the
API's log; nothing was written.

## Before you start

1. `docker compose up -d --wait`, then in `api/`: `php artisan migrate` (one new table,
   `project_members`; no existing row is written), `php artisan serve --port=8010` and
   `php artisan horizon` (the notification mail comes from the queue). In `web/`: `npm run dev`.
2. Three people in one company (Acme Films in your dev database), each in its own browser or
   private window, so you can watch them side by side:
   - **Owner**: your usual account.
   - **Member**: invite a new address as Member from Team, or use an existing member.
   - **External**: invite a new address as External.
   Mailpit (http://localhost:8030) has the invitations, the sign-in codes and the new
   "added you to a project" mail.
3. Mail: notification mail leaves only while `mail.outbound` is on
   (`php artisan feature:set mail.outbound on`, with the test environment file as `CLAUDE.md` §8 says
   for every artisan command you run against a test database; on your dev database use your own
   settings). With it off, the bell still shows the notification.
4. Walk each item on **desktop and phone** (the browser's phone view, 375 px) and in **English and
   Spanish** (Settings → language). Externals and members change language in their own Settings.

## What to walk

| # | As | What to do | What should happen |
|---|---|---|---|
| W1 | Owner | Board: create a project | You are on its People list (the creator). Its card shows your avatar |
| W2 | Owner | Project page → People: add the member, then the external | The picker lists the company's active members and externals not already on it ("· External" beside externals); a toast names each; the external has an "External" badge. No email appears anywhere on the page |
| W3 | Owner | Back to the board | The card shows three avatars (the external's in the grey tone); with five or more people, four avatars and "+N" |
| W4 | Owner | Create a second project, add nobody | Only your avatar on its card |
| W5 | Owner | Filter bar → People | The popover lists everyone on the projects you can see, with avatars. Tick the external: only the first project. Tick yourself too: still only the first (AND: every person ticked). The button says "People · 2". Escape closes it; Clear clears it. The address keeps `people=` (reload: the filter stays) |
| W6 | Member | Sign in; open the bell | "{owner} added you to a project in Acme Films". With `mail.outbound` on, the same in Mailpit, in the member's language |
| W7 | Member | Board and Projects list | Only the first project (not the second). Can move it, edit it, tick the checklist, add a link, comment. No People add or remove controls |
| W8 | Member | Paste the second project's address | "This project is not here" (the same page as a wrong address) |
| W9 | External | Sign in; Projects (externals have Projects, not the Board: P2-01 P7; corrected after the walk, F2) | Only the first project; no New project button; no Origin or Budget filter. The People filter is there |
| W10 | External | Projects list | The same one project; no Budget column; a People column |
| W11 | External | Open the project | A notice: "You see this project as an external collaborator: read only…". No Edit, Archive, budget, internal notes, comments section, checklist ticks or link form. People list visible (names and photos, no emails) |
| W12 | External | Paste the second project's address | "This project is not here" |
| W13 | Owner | Project page → People: remove the external (X), confirm | The confirmation names the person and the project; after it, the external's page says "This project is not here" on reload, and the card loses the avatar |
| W14 | Owner | Settings → Company activity | "added {person} to {project}" and "removed {person} from {project}" rows (as built after F3; the first walk saw "a person") |
| W15 | Owner | Disable the member from Team, then enable them again | While disabled the member cannot enter the company at all; once enabled they see the first project again (their place on it was kept) |
| W16 | Member | Leave the company (Settings), then you (owner) invite them back | After rejoining they see the first project again |
| W17 | Admin | (optional) Make the member an admin | An admin sees every project of the company and can add and remove people, like an owner |
| W18 | Owner | Sícala: "What projects am I on?" and "Tell me about {first project}" | Answers from the projects you can see. As the external (if Sícala is on for them): no budget, notes or comments in the answer |

Phone-specific: the People section and its picker fit at 375 px with no sideways scroll; the people
filter popover opens inside the screen; the board's card avatars do not push the card wider.

## First walk, at `8c2e0a7`: findings

| # | Finding | Kind | Fix |
|---|---|---|---|
| F1 | The People filter does not mark externals, unlike the picker; the popover's heading sits against its top edge | Defect (UI) | Each external reads "{name} · External" as in the picker (EN/ES, the picker's own key); the list has the notification panel's padding (`ProjectFilterBar.vue`) |
| F2 | W9 said externals see the Board; they have Projects, not the Board (P2-01 P7). Pedram confirmed the list works | Walk list wrong | No code. W9 corrected above |
| F3 | Company activity said "added a person to {project}" without naming the person | Defect (clarity) | The activity resource gains `person` (`{id, name}` or null): the person in `properties.person`, named at read time by their account, so someone no longer in the company is still named. The sentence is "{actor} added {person} to {project}" / "{actor} añadió a {person} a {project}" (and "removed … from"). "Someone" if the account is gone |
| F4 | = DX1 (W16): "This invitation was sent to a different email" after leave and re-invite (Claude's number for the diagnosis) | Diagnosis: no defect | The re-invitation went to a misspelled address; a leave → re-invite → accept test added (see DX1 below) |
| F5 | = DX2 (Admin): "Second factor not set up. Setting it up is closed" for Pedram's account (Claude's number for the diagnosis) | Diagnosis: no defect | The account never had a second factor; the console was used as Ops Admin (see DX2 below) |
| F6 | Sícala, asked by an external, reported the budget, notes and comments as empty: `get_project` and `search_projects` returned them as null | Defect (Sícala) | For an external the tools leave those keys out (origin, budget, internal notes, recent comments; budget in search) instead of null, and their descriptions say so; the contract test checks the exact keys. The HTTP API's shape is unchanged |
| F7 | `**bold**` shows raw in the Sícala panel | Report only | See "F7: Markdown in the Sícala panel" below; not built |

## Diagnoses (read only; accepted by Claude: no defect)

**DX1 (W16): "This invitation was sent to a different email".** The re-invitation went to a
misspelled address. Acme Films' invitation rows: `01a1df74…` to `pedarm+2@defraged.com` (member,
2026-11-15 13:45:40 UTC, live) and the earlier `01a1d5e0…` to `pedram+2@defraged.com` (accepted
2026-11-13). The token opened was `01a1df74…`'s; the account signed in was `pedram+2@defraged.com`
(`01a1d5e0-1e8f…`). The log has four `company.invitation.accept_refused {"reason":"email_mismatch"}`
lines for that pair (13:45:56, 13:48:03, 13:49:48, 13:51:59). `AcceptInvitation.php:125` compares the
two emails; they differ by the typo, so the refusal was right in any browser. Inviting also created
an `invited` account for the misspelled address (harmless).
Leave → invite again → accept was not covered by a test (the existing rejoin test re-adds the
person with a helper). Added, before any fix: `ProjectPeopleAccessTest` "leave, invited again by
email, accept with the new link: the same account rejoins and sees its project (walk DX1)", which
invites the address in another letter case. It passed on first run, with no code change.

**DX2: "Second factor not set up. Setting it up is closed" for `you@example.com`.** That account
(Acme Films owner, platform admin) has never had a second factor: `user_second_factors` holds one
row, for `ops@prodmee.test` (confirmed 2026-11-14 20:04:20 UTC); the only `second_factor.enrolled`
event is that one, and there is no `second_factor.reset` event at all. Every admin request by
`you@example.com` since P1-07 was refused `second_factor_required` (`RequireSecondFactor.php:24`;
2026-11-14 20:02, 22:04, 22:39, 23:26, 23:30 and 2026-11-15 00:33 UTC). "About 05:05" local (CET)
is 04:05 UTC, when `ops@prodmee.test` disabled and re-enabled `pedram+2` from the console: the
console worked for Ops Admin, the account created for the P1-07 walk. Nothing changed the second
factor. To use the console as `you@example.com`, Pedram opens its enrolment window
(`php artisan user:second-factor --email=you@example.com --open`) and enrols.
`you@example.com`'s `users.updated_at` is 2026-11-15 03:22:17 UTC, a write with no log line or
activity row. It is unexplained; most likely a language change during the P2-01 re-walk (profile
changes write no activity). It cannot touch the second factor, which has its own table.
Claude Code's commands and the dev database: Pest and the gate board use `prodmee_test`
(`phpunit.xml:44`, forced), e2e uses `prodmee_e2e` (`web/e2e/env.ts:34`), the image smoke test
`prodmee_smoke`; no test account exists in the dev database (9 users, all made by hand). Two
structure-only writes reached it in the past, neither touching second factors: a plain
`php artisan migrate` on 2026-11-13 17:04 UTC (while helping with a sign-in problem) and the P1-06
S1 incident on 2026-11-14 11:47 UTC (`P1-06-dev-database.txt`). Everything else was reads.

## Claude's review (same commit)

- **R1.** `ProjectAccess::audience()` fails closed: only owner, admin and member are internal; any
  other or missing role gets the external audience. Test: "the audience fails closed…" (seven
  roles, including an unknown, an empty and no role); break-revert WR1.
- **R2.** The `added_to_project` notification opens the project (its id is in the data) when the
  person can still see it, asked in the notification's own company; otherwise it leads to the
  notifications page. Unit tests in `NotificationList.spec.ts`; e2e: the member opens it from the bell.
- **R3.** The e2e wait for the sign-in code limit (`fe836a7`) is accepted as it is.
- **R4.** For the record: plan conditions C3 and C4 are D7 amendments (a) and (b).

## F7: Markdown in the Sícala panel (report; not built)

The panel has never rendered Markdown. Since P1-06 S5 (`ab1618b`, 2026-11-14) a reply is shown as
text with `white-space: pre-wrap` (`SicalaPanel.vue:313`; the user's own message at `:297`). There
is no `v-html` and no Markdown library. The system prompt asks for "short paragraphs or short lists"
(`SystemPrompt.php:22`) and says nothing about Markdown, so the model often writes `**bold**` and
`- ` lists, which show raw. So yes, `**bold**` appearing raw is P1-06 behaviour, not a P2-02 change.

Proposal (tech debt TD-057, trigger: the next chunk that touches the Sícala panel, P2-06 at the
latest): render a small safe subset (paragraphs, line breaks, `**bold**`, `*italic*`, bulleted and
numbered lists, inline code) with our own parser that builds Vue nodes: no `v-html`, no new
dependency, tests that markup and links in a reply stay text. Until then, a one-line prompt change
("plain text, no Markdown") would hide most of it, but it is not reliable.

## Gate board after the fixes

Run at a commit with a clean tree (Claude's check of `3d3870f`: every gate board is run at a commit
from now on): `P2-02-gate-board-walk.txt`, its header showing the commit and no modified file.
Earlier runs, kept whole:
- `P2-02-gate-board-walk-run1.txt`: failed two gates, Larastan (the new F3 test read the JSON
  untyped) and the contract (the regenerated spec and client were not yet staged).
- `P2-02-gate-board-walk-run2.txt`: every gate green, but run before `3d3870f` was committed (its
  header shows `8c2e0a7` and modified files).

After `3d3870f`, `person.id` was typed as a string in the spec and the client (it is never null
inside `person`; a row about no person has `person: null`): the resource builds `person` in a typed
method. That change is in the commit the board was run at.

Result at `ddc9374` (clean tree): **every gate green** (17 of 17 exit 0). Pest 778 passed (4611
assertions); Larastan no errors; Vitest 195 passed (47 files); contract unchanged; e2e 28 passed
(preview) and 28 passed (dev server); web and image smoke tests passed; actionlint ok.

## Re-walk, after `P2-02: walk fixes (half 1)`

| # | As | What to check |
|---|---|---|
| F1 | Owner, then external | Board/Projects → People: the external reads "{name} · External" (Spanish "· Externo", as the picker); the heading has space above it; desktop and phone 375 px |
| F3 | Owner | Settings → Company activity: "added {name} to {project}" and "removed {name} from {project}", EN and ES; still named after that person leaves the company |
| F6 | External (Sícala on) | "Tell me about {first project}": no line about budget, notes, origin or comments being empty or missing; "What projects am I on?": no budget |
| R2 | Member | Added to a project: the bell's notification opens the project; after being removed from it, the same notification opens the notifications page |
| W16 | Owner, member | Revoke the `pedarm+2` invitation, invite `pedram+2@defraged.com`, accept as that account: the first project is back |
| W9 | External | Projects (not the Board) as corrected |

**Re-walk by Pedram at `827c0d6`: passed** (F1, F3, F6, R2, W16, phone width, Spanish).

---

## Half 2 walk (co-productions)

Status: **Walk and re-walk passed (Pedram, 2026-11-16)** · Written by: Claude Code · Branch
`chunk/p2-02-access`, not pushed (half 2 built at `4c460b4`; walk fixes `606cfc9`; review fixes
`f385183`).

PROD-DATA RISK: NONE. Local stack only. Three new tables, empty until you use them; no existing
row is written. Run `php artisan migrate` on your dev database first.

### Before you start

- Two companies, each with **an owner, an admin and a member**, in separate browsers or private
  windows: **Acme Films** (the owner company) and a second company, **Beta Studio** or a new one
  (the partner). For a clean partner, use a person who is **not** a member of Acme (C11).
- Mailpit (http://localhost:8030) has the invitation emails; `mail.outbound` must be on for email
  (the bell works either way).
- Walk on **desktop and phone** (375 px), in **English and Spanish**.

### What to walk

| # | As | What to do | What should happen |
|---|---|---|---|
| H1 | Partner owner | Company settings → Partner code → "Make a code" | A code `XXXX-XXXX-XXXX`. "Replace the code" asks first; the old code then stops working |
| H2 | Partner member | Company settings | No partner code section (owners and admins only) |
| H3 | Acme owner | A project → "Co-producing companies" → invite with a wrong code | "No company has this code." Nothing is listed |
| H4 | Acme owner | Invite with the partner's code, **Can edit** | A row "Invitation pending", **no company name** (P6). The partner's owners and admins get a bell notification and an email |
| H5 | Acme member | The same project | No "Co-producing companies" section |
| H6 | Partner owner and admin | Board | A blue notice: "Acme Films invites you to co-produce "…" (Can edit) · sent by … on …". **Nothing else** of the project (C9) |
| H7 | Partner member | Board | No invitation notice (D7 b) |
| H8 | Partner owner | Accept | The project appears on the board with **Coprod** and **ACME FILMS**; Acme's owner is told and now sees the partner's name |
| H9 | Partner owner | Open the shared project | "Shared by Acme Films · you can edit it", "Acme Films × <partner>" under the title. Budget shown; **no internal notes, no origin**. Comments visible (edit) |
| H10 | Partner owner | Edit → change the logline → Save | Saved. The form has **no Origin and no Internal notes** fields |
| H11 | Partner owner | Tick a checklist item, add a link, post a comment, delete your own comment, move the card on the board | All work (P11). Acme's activity log shows each one with your name |
| H12 | Partner owner | Try to delete Acme's comment | No delete button on it |
| H13 | Partner owner | Paste the address of another Acme project | "This project is not here" |
| H14 | Partner owner | "Your people on this project" → add a member | Only your **members** are offered (no externals, no owners); the member is told and then sees the project |
| H15 | Partner member not added | Board | The shared project is not there |
| H16 | Acme owner | Change the partner's access to **Can read** | The partner's page now says "you can read it"; no Edit, no comments section, no Move on the card |
| H17 | Acme owner | Archive the project, then restore it | The partner's owners get "archived" and "restored" in the bell (no email). While archived, the partner sees it only with "Archived only", read-only |
| H18 | Acme owner | Invite a second time while one is open | "That company is already invited or co-producing this project." |
| H19 | Partner owner | Decline an invitation (invite again from another project) | Acme sees "Invitation declined" without your name, and is told without it |
| H20 | Partner owner | On the shared project: "Leave co-production" → confirm | Back to the board; the project is gone; Acme's owner is told; Acme's row says "Ended" |
| H21 | Acme owner | Remove a partner (invite, accept, then remove) | The partner's access ends at once; its owners are told |
| H22 | Third company owner | Paste a shared project's address | "This project is not here" |
| H23 | Acme owner | Board filter "Co-production" → "Co-productions" / "Own only" | Only shared projects, or only those without a partner |
| H24 | Sícala (partner owner) | "What projects do we co-produce?", "Tell me about <shared project>" | Found, with the budget and who shares it; no notes or origin; comments only with edit |
| H25 | Platform admin | Suspend Acme, then reactivate it | While suspended the shared project leaves the partner's board and its page says "not here"; after reactivation it is back (C8) |

Phone: the Partners section, the invite form, the invitations notice and "Your people" fit at 375 px
with no sideways scroll.

### Half 2 walk by Pedram, at `d9941d4`

H1–H24 pass, desktop and phone. **H25 was not walked at first** (walked later the same day and
passed, see below; suspending Acme from the platform console;
C8 is covered by `PartnerReadsTest`, `PartnershipsTest` and `PartnerSetterTest`, not by a walk).
**H2 as built:** a partner's member has no Company settings at all (members never had it), so
there is no partner code section to see; the row's expectation holds.

Findings and the fixes in `P2-02: walk fixes (half 2)`:

| # | Finding | Kind | Fix |
|---|---|---|---|
| G1 | H9: the People list mixes both companies' people with nothing saying who is whose, and says nothing of the owners and admins who see the project without being on it | Change (Pedram) | The list is grouped by company, the owner company first, a heading each, its people under it, and under each company one line: "Owners and admins of {company} also see this project." / "Los propietarios y administradores de {company} también ven este proyecto." Nobody is listed by name who is not on the project; never an email. A partner sees the owner and itself, never another partner. A project with no partner keeps one list with no heading. The owner can remove only its own people here. The API adds `companyId` to each person and `meta.companies` (owner first) to the list. Card avatars unchanged |
| G2 | H11: a partner person's writes appear only in the owner's log; the partner's own owners cannot see what their people did | Ruling P13 changed to B (Pedram) | Every partner write is recorded in **both** logs: the owner's as before (with `as_company_id`), and the partner's own, written in the partner company after setter S7 has ended (no cross-tenant write), in the same transaction, about the partnership. The partner's log names the project through `PartnerAccess` at read time (tenancy.md **X5f**), while the partnership is pending or active and the owner active; otherwise "a project no longer shared" / "un proyecto que ya no se comparte". A third company's log has nothing |
| G3 | The project card, after Pedram's inspiration | Change (UI) | Line 1 the format (· genre) in small caps with "Coprod" beside it, the owner company's name under it on a shared project; the title bold, up to two lines; the tagline (else logline), up to two lines, muted; one row with four avatars and "+N" on the left and the budget on the right, never wrapping; a full-width bar with the percentage at its right once an item is done (red, 4 px, as the prototype). Container queries tighten the padding, avatars and budget on narrow cards so nothing is clipped at the 190 px column. Found while checking: the avatars never overlapped (P2-02 half 1: `PeopleStack`'s second `:deep()` was not compiled, so the browser dropped the rule); fixed |
| G4 | Co-production notifications open nothing | Answer already given | Each co-production notification stores the recipient's own company (`data.company`); opening it shows the project in that company when they can see it there, otherwise that company's board (an invitation waits on the board); a company they are no longer in leads to the notifications page |
| G5 | H2 and H25 | Record | Above |

### The "Unhandled error during execution of mounted hook" warnings (Claude's first check)

All 32 warnings in the half 2 gate board's e2e (14 in half 1's) were requests cut off by
navigation: a section's `onMounted` request was still in flight when the test moved on, the browser
aborted the `fetch`, and the rejection went unhandled in the component. None was a refusal: the
only 4xx near any of them was `GET /projects/{id}` → 404 on the C3 "not here" page, which
`ProjectPage` handles (in `apiFetch` a 4xx is a typed answer every caller checks).

| Component | Request | Around (all as the owner company, internal) | Half 1 | Half 2 |
|---|---|---|---|---|
| `ProjectComments` | `GET /projects/{id}/comments` (200 on the server) | `newProject()` leaves the page at once | 5 | 9 |
| `ProjectPartners` | `GET /projects/{id}/partners` (200) | the same | — | 7 |
| `ProjectPeople` | `GET /company/members?limit=100` (200) | the same | 2 | 5 |
| `PartnerInvitations` | `GET /company/partner-invitations` (on mount 2, on a company switch 2) | the board, then a company switch | — | 4 |
| `BoardPage` | `GET /slate/options` (through `slate.load()`) | a company switch | 2 | 2 |
| `ProjectFilterBar` | `GET /projects/people` | a company switch | 2 | 2 |
| `MembersPage` | the member list | the switch-company spec | 2 | 2 |
| `ProjectPage` | `slate.load()` and the project | a fast navigation | 1 | 1 |

The production build records nothing for a page that is left (the document is gone). A real defect
was behind them: when a section's request fails **while the page stays** (offline, a proxy's error
page), the production build logs an uncaught `TypeError: Failed to fetch`, the dev server a page
error, and the section stays empty with no error notice.

**Fixed** in `apiFetch` (`web/src/api/http.ts`), the one place every request goes through: it no
longer rejects. A request that got no answer is status 0 with an empty body, and a body that is not
JSON is an empty one with its status; every caller already treats a status it does not expect as a
failure (success is always a 2xx check), so every section shows its own error state instead of
throwing. **This differs from the fix I proposed** (an `attempt()` helper in each of the eight
components, then an audit of the other loaders): one change covers every loader and every button
at once, and a forgotten component cannot bring it back. Its cost is that status 0 is not in the
generated response types; no caller reaches a success branch without a 2xx check (checked: 62
`=== 200`, 24 `!== 200`, the 201/202/204 checks, and the admin store's `!== 403`, which returns the
answer to its caller). Tests that fail on an unhandled error: `http.spec.ts` (a rejected and an
aborted `fetch` resolve with status 0; an HTML 502 keeps its status), `NotificationList.spec.ts`
(a status 0 leads to the notifications page), and in the e2e `guard()` now fails on any
"[Vue warn]: Unhandled error" warning, and `slate-coproduction.spec.ts` aborts `GET …/partners`
while the page stays and expects "The partner companies could not be loaded."

### Re-walk, after `P2-02: walk fixes (half 2)`

| # | As | What to check |
|---|---|---|
| G1 | Acme owner, then partner owner, then partner member on the project | The shared project's People: "Acme Films" with its people, then the partner company with its people, each with "Owners and admins of … also see this project."; no remove button on the partner's people for Acme; the partner sees only Acme and itself (with a third company also on the project). A project with no partner: one list, no heading. EN and ES, desktop and phone 375 px |
| G2 | Partner owner | Edit the shared project, tick an item, move the card; then Settings → Company activity: each one, about the project by its title. Acme removes the partner: the same rows read "a project no longer shared". Acme's log still shows each write with the partner person's name |
| G3 | Owner, partner (edit and read), external | The board at 1280, 1440 and 1920 px and on the phone: the card's lines as in G3; four avatars and "+N" with the budget on one row; nothing cut at the right edge; the ⋯ Move menu still opens; a read-only partner and an external see the card without Move |
| G4 | Partner owner, Acme owner | Bell → "invited you" opens the partner's board (in the partner company even if Acme is active); "accepted", "left" open the project in Acme; after a removal, "removed" opens the partner's board |
| — | Any | With the board open, stop `php artisan serve`, then open a project from the board: the page says it could not be loaded instead of staying blank; start the API again and it loads |
| H25 | Platform admin | Optional: suspend Acme, then reactivate it (C8) |

**Re-walk by Pedram after `2327a18`: passed** (G1–G4, the stopped-API check, Spanish, phone width).
**H25 walked by Pedram (2026-11-16): passed.** H24 (Sícala as the partner owner, against the real
service) is half 2's real-API evidence for Sícala (Pedram's ruling, 2026-11-16).

**CI red at `4104000`** (run 43783482686): the G3 card check at 1440 px found the budget 1 px past
the padding with the CI runner's fonts. Fixed in `10b7eb7`: the people-and-budget row wraps when
they do not fit (the budget on its own line, right-aligned); nothing shown changes. Nothing to
re-walk unless the budget is seen on its own line on a narrow card.
