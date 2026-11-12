# P1-02 walk

Status: Passed · 2026-11-12 · Walked by: Pedram · Recorded by: Claude Code
Tip walked: `9234ca3` (`chunk/p1-02-companies`, `P1-02: review fixes`)

PROD-DATA RISK: NONE — local stack only (Pedram's local dev database and Mailpit).

| # | What was checked | Result |
|---|---|---|
| W1 | Sign in: home shows "Acme Films · Owner" and the Members link | **OK** |
| W2 | Invite a second email as Member | **OK** |
| W3 | Accept in a private window as the invitee: the token is removed from the address bar, and their home shows Acme | **OK** |
| W4 | Create Beta Studio with `company:create` and switch company | **OK** |
| W5 | Change the second person to Admin | **OK** |
| W6 | Disable them: their window shows "You no longer have access to that company" | **OK** |

Also observed: opening the invitation link while signed in as a different email was refused with
the "sent to a different email" message, as designed (D5, `invitation_email_mismatch`).

Outcome: walk passed. Claude cleared the push on 2026-11-12.
