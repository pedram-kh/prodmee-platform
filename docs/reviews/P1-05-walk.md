# P1-05 walk

Status: Passed · 2026-11-13 · Walked by: Pedram · Recorded by: Claude Code
Tips walked: `3a377ba` (first walk, `P1-05: review additions`) and `e5d85ea` (re-walk of W6,
`P1-05: walk fixes`) on `chunk/p1-05-notifications-activity`

PROD-DATA RISK: NONE — local stack only (Pedram's local dev database, the dev server, Horizon,
Mailpit). The walk's setup ran the eight P1-05 migrations (structure only) on the local database.

## First walk, at `3a377ba`

| # | What was checked | Result |
|---|---|---|
| W1 | The bell in the header bar | **OK** |
| W2 | Invite a Mailpit-only address as Member; accept in a private window | **OK** |
| W3 | The inviter's bell counts the acceptance; the panel on its own surface; Mark all as read | **OK** |
| W4 | A role change reaches the invitee's bell and Mailpit, in their language | **OK** |
| W5 | Company Activity: role change, acceptance, invitation, newest first; filter by event | **OK** |
| W6 | Sign-in history lists a failed attempt before a sign-in | **FAILED** |
| W7 | Email for role changes off: the bell shows it, no mail | **OK** |
| W8 | `mail.outbound` off: no invitation mail, the sign-in code still arrives | **OK** |
| W9 | Phone width (375px): one header row with the bell; the panel above the page | **OK** |

**W6 failure.** A refused code that no longer existed was not listed in Sign-in history. It was
used: consumed by sign-ins that then failed on the server, while the P1-05 tables were not yet
migrated. Such an attempt was refused with reason `no_code`, which inventory I1 left unrecorded.
Fixed in `e5d85ea` (`P1-05: walk fixes`):
- under ruling A, an attempt with no live code is recorded as "Code no longer valid" when the
  account had a code issued in the last 10 minutes;
- an API test reads the record after each 422, and an e2e step enters a wrong code and retries a
  used one;
- break-reverts W6a and W6b.

The review's "Walk and walk fixes" section has the cause, the log evidence and the tests.

Setup issues during the walk, none of them a product defect:
- Sign-in codes did not arrive while the worker was `queue:work`, which skips the `critical`
  queue. The walk runs Horizon.
- Before the migrations ran, sign-in answered with a 500.
- Later, the API was restarted without `--port=8010`, so the web dev server's proxy had no API.

## Re-walk, at `e5d85ea`

| # | What was checked | Result |
|---|---|---|
| W6 | A wrong code, then the right one: Sign-in history lists "Wrong code" next to "Signed in" | **OK** |

## Question during the walk

**Pedram:** why does my notifications list hold only one item?

**Answer:** a person is never notified of their own actions (D5: never the actor). Pedram's own
invitations and role changes notify the other person, not him; his list held what others did that
concerned him. The company's Activity page holds the full record of everyone's actions. No
change.

The CI workflow change (`pcntl, posix` in the `api`, `contract` and `e2e` `setup-php` steps) was
cleared by Claude.

Outcome: walk passed. Claude cleared the push on 2026-11-13.
