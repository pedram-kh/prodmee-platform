# P2-02 walk (half 1: members and externals)

Status: **Ready to walk** · 2026-11-15 · To walk: Pedram · Written by: Claude Code · Branch
`chunk/p2-02-access`, not pushed. Half 2 (co-productions, S7–S13) is not built.

PROD-DATA RISK: NONE. Local stack only (Pedram's dev database, the dev server, Horizon and Mailpit).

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
| W9 | External | Sign in; Board | Only the first project; no New project button; no Origin or Budget filter; no ⋯ Move menu on the card and dragging does nothing. The People filter is there |
| W10 | External | Projects list | The same one project; no Budget column; a People column |
| W11 | External | Open the project | A notice: "You see this project as an external collaborator: read only…". No Edit, Archive, budget, internal notes, comments section, checklist ticks or link form. People list visible (names and photos, no emails) |
| W12 | External | Paste the second project's address | "This project is not here" |
| W13 | Owner | Project page → People: remove the external (X), confirm | The confirmation names the person and the project; after it, the external's page says "This project is not here" on reload, and the card loses the avatar |
| W14 | Owner | Settings → Company activity | "added a person to {project}" and "removed a person from {project}" rows (the person is not named in the row: see the review, "Deviations") |
| W15 | Owner | Disable the member from Team, then enable them again | While disabled the member cannot enter the company at all; once enabled they see the first project again (their place on it was kept) |
| W16 | Member | Leave the company (Settings), then you (owner) invite them back | After rejoining they see the first project again |
| W17 | Admin | (optional) Make the member an admin | An admin sees every project of the company and can add and remove people, like an owner |
| W18 | Owner | Sícala: "What projects am I on?" and "Tell me about {first project}" | Answers from the projects you can see. As the external (if Sícala is on for them): no budget, notes or comments in the answer |

Phone-specific: the People section and its picker fit at 375 px with no sideways scroll; the people
filter popover opens inside the screen; the board's card avatars do not push the card wider.
