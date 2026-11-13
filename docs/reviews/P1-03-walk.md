# P1-03 walk

Status: Passed · 2026-11-13 · Walked by: Pedram · Recorded by: Claude Code

PROD-DATA RISK: NONE — local stack only (Pedram's local dev database, the dev server at
http://localhost:5180, and Mailpit).

## First walk — tip `9a09887` (`P1-03: docs`)

| # | What was checked | Result |
|---|---|---|
| W1 | Login page: dark card, red top bar, logo, "One platform · three doors"; sign in by code | **OK** |
| W2 | Sidebar and company switcher | **OK** |
| W3 | User menu: language switch, sign out | **FAILED**: the menu had no surface; its items were drawn over the Home and Team nav items (F5) |
| W4 | Invite dialog (Escape closes, focus returns; invite sent) | **OK** |
| W5 | Role changes and confirmations (owner asks first; Admin direct; disable opens on Cancel) | **OK** |
| W6 | Phone layout at 375px (one-row header, stacked rows, drawer) | **OK** |

The finding became walk fixes F5–F7 (`P1-03-review.md`, "Walk fixes"):
- **F5:** the menu's scoped styles never reached Reka's teleported content. On phones, the menu
  also opened under the drawer.
- **F6:** a new e2e overlay assertion, plus the dev-server run.
- **F7:** why no earlier gate or screenshot showed it.

## Re-walk — tip `ee7062c` (`P1-03: walk fixes`)

| # | What was checked | Result |
|---|---|---|
| W3 | User menu: opens on a solid panel; the language switch works from it | **OK** |
| W7 | The user menu at desktop width and above the phone drawer; the invite dialog still looks right | **OK** |

## Also observed

- With several companies and none chosen, the switcher shows "—" rather than a prompt to choose a
  company. This is P1-02 behaviour, recorded as TD-025 (trigger: P1-04).

## Outcome

Walk passed on 2026-11-13. Claude cleared the push.
