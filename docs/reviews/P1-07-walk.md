# P1-07 walk

Status: **Passed** · 2026-11-14/15 · Walked by: Pedram · Recorded by: Claude Code · Branch
`chunk/p1-07-admin`. First walk at `382c335`: W1–W13 exercised, eight findings (F1–F8), fixed in
`6deb61a` (`P1-07: walk fixes`). Re-walk at `6deb61a`: F1–F7 all passed. One new finding, deferred
by Pedram (TD-052). Live-ai run by Pedram at `382c335`: 4 passed. Claude reviewed `6deb61a` and
cleared the push.

PROD-DATA RISK: NONE. Local stack only: Pedram's local dev database, the dev server, Horizon and
Mailpit. While diagnosing F2, Claude Code only read the dev database (`features`,
`platform_activity`, `company_activity`, `company_user`) and the API's request log. Nothing was
written.

## First pass, at `382c335`: findings

| # | Finding | Kind | Fix |
|---|---|---|---|
| F1 | "Powered by Prodmee" should sit at the bottom left of the sidebar, directly above "System status", in the phone drawer too | Pedram's decision | Moved into the sidebar footer, above "System status" (one component serves the sidebar and the drawer) |
| F2 | The console switched a company's Sícala off ("Acme Films · off" on the Flags tab), but members still saw the orb after a reload | **Defect** | A status answer is kept only if it is for the scope still chosen (cause below) |
| F3 | Empty-state messages showed under tables that had rows ("Nothing recorded this month.", "Not in any company.") | **Defect** | `PmTable` takes an `empty` message and shows it only when there are no rows. The slot that always rendered is gone |
| F4 | The last-owner refusal said "a company above", but the list is below; which companies block the disable was not shown | Defect (wording) | The refusal now points to the companies marked "Last owner" below (EN/ES), and the API returns `lastOwner` for each membership |
| F5 | On the user's companies, "Status" was the membership's status and read as a contradiction next to a disabled account | Clarity | The column is now "Membership" / "Membresía". A disabled account shows a note that its memberships are kept and resume if it is enabled again |
| F6 | On a company or user detail page the wrong tab was highlighted (Pedram came from Usage) | Defect | The section's tab is chosen by the page's path, with `aria-current="page"` |
| F7 | Toggles should be a design-system switch, used for every on/off setting; on the Flags tab `sicala.enabled` should list every company with its own switch | Pedram's decision | `PmSwitch` (role="switch", keyboard, focus ring, On/Off in EN/ES). Used for the flags, the company page and Settings → Sícala. The Flags tab lists every company |
| F8 | Why is the second factor asked on entering the admin area, not at sign-in? | Question | Answered below; no change |

## F2: the cause

The server was right all along. The console and the app read and write the same flag
(`sicala.enabled`) in the same Pennant scope (`company:<id>`). The company's status endpoint showed
a console switch at once (the new `AdminFlagsTest` case). There is no Pennant cache across requests,
and the response is `Cache-Control: no-cache, private`.

The defect was in the web app's Sícala store. Right after a sign-in no company is stored yet. The
shell, on mounting, asked for the **personal** Sícala status, which is always on because personal
conversations are not gated. A moment later the company was chosen (automatically for someone in
one company, or from the switcher), and the store asked for the **company's** status. Both answers
were written to the same place, and nothing checked which scope an answer was for. Whichever
arrived last won. When the personal answer came back after the company's, the orb appeared in a
company where Sícala was off.

Evidence:

- **The dev database:** the admin switched Acme Films off at 20:09 UTC, and an owner switched it
  back on from Settings → Sícala at 22:40 UTC.
- **The request log while it was off:** each sign-in asks `GET /me/sicala` (the personal status)
  first and `GET /company/sicala` straight after. At 23:35:17 local time both went out in the same
  second.
- **A unit test** that delays the personal answer reproduces it (`sicalaStore.spec.ts`).
- **An e2e step reproduces it in a real browser:** a second browser with the owner's token, no
  company stored, and the personal answer held back 1.5 s. Break-revert WF2e shows that step
  failing (`Expected: 0, Received: 1`) without the fix.

The fix: `loadStatus` remembers which scope it asked for and drops the answer if the chosen scope
has changed. The conversation list and the open conversation had the same race (a personal list
could appear inside a company), and got the same guard.

**Why the e2e console step did not catch it.** That step checked only the admin's read-back (the
switch's state on the console page). It never looked at what a member sees. Its owner page also
always reloaded with the company already stored, so the personal status was never asked and the
race could not happen. The step now does both. After switching off, the owner reloads and the orb
is gone. Then, in a second browser with no company stored and the personal answer arriving last,
the orb stays gone after choosing the company and after a reload. After switching back on from the
Flags tab, the orb returns.

## F8: the second factor is asked on entering the admin area, by design

Pedram's question: why is the code asked when opening Admin, and not at sign-in?

The answer is in the plan (D5). The second factor protects the platform admin area, not the
account. Signing in by email code is enough for everything else the account does: its companies,
its profile, Sícala. That ordinary use does not need the authenticator.

The code is asked the first time the admin area is opened on a device, and that pass lasts
12 hours on that device (P2). Sensitive actions (suspend, disable, switch a flag) ask again if the
code is older than 15 minutes (P3).

Asking at sign-in would put the authenticator in front of every sign-in, including the many with no
admin work in them, without making the admin area safer. The pass is bound to the device's token
either way (P1).

No change unless Pedram decides otherwise.

## First walk, at `382c335`

Pedram exercised W1–W13 (`P1-07-review.md`, "For Pedram's walk"). The eight findings are in the
table above; everything else in those steps worked as written.

## Re-walk, at `6deb61a`: passed

| # | What was checked | Result |
|---|---|---|
| F1 | With a company chosen: "Powered by Prodmee" at the bottom left, directly above "System status"; the same in the phone drawer | **Passed** |
| F2 | The console switches a company's Sícala off: a member reloads, and the orb is gone. Also after signing out and in again | **Passed** |
| F3 | Usage on a company page and the user's companies: no empty message under a table with rows | **Passed** |
| F4 | Disabling the last owner: the message points to the companies marked "Last owner" below, and only those are marked | **Passed** |
| F5 | A disabled account: the column reads "Membership", with the note that memberships are kept | **Passed** |
| F6 | From the Usage tab, open a company, then a user: Companies, then Users, is highlighted | **Passed** |
| F7 | The switches on the Flags tab (every company), the company page and Settings → Sícala; each asks for a fresh code where the console needs one; both console places show the same state | **Passed** |

**New finding, deferred (Pedram's decision): TD-052.** Right after the second-factor code is
accepted, the Companies table is empty until the page is refreshed. Likely cause: the page asks
for its list when it mounts, while the gate still shows the code prompt. That request is refused
(`second_factor_required`), and nothing asks again once the gate opens. Trigger: the first chunk
of phase 2 (P2-01).

## Live AI run (C4)

Pedram ran `--group=live-ai` at `382c335` with his own key: **4 passed (35 assertions)**, at a cost
of **US$0.00133**. The walk fixes did not touch the Sícala API or its tools; the web store change
(F2) is covered by the unit tests and e2e.
