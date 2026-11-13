# P1-04 walk

Status: Passed · 2026-11-13 · Walked by: Pedram · Recorded by: Claude Code
Tip walked: `986e5cb` (`chunk/p1-04-profiles-files`, `P1-04: docs`)

PROD-DATA RISK: NONE — local stack only (Pedram's local dev database, the dev server, the local
SeaweedFS bucket and Mailpit).

| # | What was checked | Result |
|---|---|---|
| W1 | With two companies and none chosen, the switcher reads "Choose a company" and home prompts to choose one (TD-025) | **OK** |
| W2 | Profile edited (headline, roles, location, languages, specialties, link, credit), saved and shown | **OK** |
| W3 | An `http` IMDb link refused, with the server's message under the field | **OK** |
| W4 | Photo upload: progress, processing, then shown on the profile and in the sidebar user row | **OK** |
| W5 | An SVG and an oversized file refused | **OK** |
| W6 | Company settings saved; the logo shown on the page and beside the company switcher | **OK** |
| W7 | Team: a member's card on its own surface, with View profile | **OK** |
| W8 | Phone width (375px) | **OK** |

The CI workflow change (`gd, exif` in the three `setup-php` steps) was cleared by Claude.

Outcome: walk passed. Claude cleared the push on 2026-11-13.
