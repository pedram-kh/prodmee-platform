# P1-01 walk

Status: Passed · 2026-11-12 · Walked by: Pedram · Recorded by: Claude Code
Tip walked: `9fec72a` (`chunk/p1-01-login`, `P1-01: review fixes`)

PROD-DATA RISK: NONE — local stack only (Pedram's local dev database and Mailpit).

| # | What was checked | Result |
|---|---|---|
| W1 | Request a code for an existing account: the code arrives in Mailpit | **OK** |
| W2 | A wrong code is refused; the right code signs in | **OK** |
| W3 | Home shows the user's name; the language switch works and survives a refresh | **OK** |
| W4 | Sign-out returns to the login page; `/` then redirects to login | **OK** |
| W5 | An unknown email shows the same message as a known one, and no mail arrives | **OK** |

Outcome: walk passed. Claude cleared the push on 2026-11-12.
