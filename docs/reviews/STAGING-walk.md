# Staging — walk

**Walk: done (Pedram, 2026-12-06; ruling S1).** The Staging walk (W1–W10, merged into the one list). Pedram walked staging, steps 1–47 of the merged list in `CH-010-review.md`; the fixes he asked for are CH-011 (`CH-011-review.md`). The Staging phase is closed.

One walk, at the end of the Staging phase (Pedram). Everything is on the staging address,
**https://dzcir7kfa8py8.cloudfront.net** — no local Terminal tabs. Desktop in English, then the phone in
Spanish (the language menu in your profile, or the sign-in page's language). Staging sends no mail: at
sign-in, request a code, then type **your fixed code**.

Seed accounts (fictional): olivia@ (Lumen owner, committee), adam@ (Lumen admin, committee, Gut-check
approver), maria@ (member, Initial review approver), leo@ (member, committee), ines@ (member), eva@
(external), nora@ (Northlight owner, co-producer), sam@ (Northlight member) — all `@example.test`.

| # | Step | Account | What to look at | Result |
|---|---|---|---|---|
| W1 | Open the address, signed out. Switch the page to Spanish and back | — | The "Staging" notice above the sign-in form, in English and in Spanish (CH-005 L1) | |
| W2 | Sign in: email, "Send me a code", type the fixed code | olivia@example.test | You are in; the board shows ten projects with covers (CH-005 L2) | |
| W3 | Sign out; request a code again; type a wrong six-digit code | olivia@example.test | "That code didn't work" (CH-005 L3) | |
| W4 | Sign in as the platform admin with the fixed code; open /admin | the admin email from the report | It asks you to set up the authenticator; scan the QR code with your app, enter its code; keep the recovery codes | |
| W5 | Sign out and in again as the admin; open /admin; first type the fixed code where it asks for the authenticator code, then the app's code | the admin email from the report | The fixed code is refused there; the app's code opens the console | |
| W6 | In the console: Companies, then Users; suspend **Northlight Studio**; then sign in (phone, Spanish) as Nora and try the board and Sícala; back as admin, restore Northlight | admin; then nora@example.test | Nora cannot work while Northlight is suspended (TD-045 and TD-046 from the outside); after restore she can | |
| W7 | Create a project; on it, upload a cover image and a PDF from the browser; open the PDF; upload a short video and play it | olivia@example.test | Uploads go straight to storage from the staging address (TD-007); the cover shows on the card; the video plays | |
| W8 | Ask Sícala something about your projects ("Which projects are in development?"), then a long one (for example "Write a 2,000-word synopsis of one of them") | olivia@example.test | A real answer on the staging key; the long one runs past 30 s and ends cleanly (CH-006) | |
| W9 | Greenlight on **Copper Sky** (it waits at Quadrant analysis): as a committee member score the quadrants; then move it on to the committee vote; vote as the committee | leo@, adam@, olivia@example.test | The stages, the votes and the decision log; the status pill on the project | |
| W10 | As Olivia, open the showcase "Lumen slate 2026", copy its client link, open it in a private window | olivia@example.test | The showcase opens without signing in; no sideways scroll on the phone | |

Left out, each proven by a test or a smoke check: the CSP and security headers and "do not index"
(`deploy-staging` smoke checks; TD-013), the bucket refusing another origin (TD-007 preflight, deploy log),
the authenticated API through CloudFront never cached (`staging:smoke-auth`, C1), the key check
(`app:check-key`), the fixed code's limits and lockout (`FixedCodeTest`), the admin refusal at the second
factor (`FixedCodeTest` "(d)"), a suspended company's stream and jobs (`SuspendedStreamTest`,
`SuspendedCompanyJobsTest`), every Greenlight rule (`DecideStageTest`, `CloseVoteTest` and the rest),
the no-expiry enrolment (`NoExpiryEnrolmentTest`).
