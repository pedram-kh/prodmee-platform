# Feature flags

Status: v1.6 · 2026-12-08 (CH-012: `content.enabled`, a global flag a company can be kept out of; staging: off, and `signup.open` off) · v1.5 · 2026-12-06 (P4: `signup.open` built; on on staging by Pedram's ruling) · v1.4 · 2026-11-30 (CH-007 F7: `sicala.show_costs`) · v1.3 · 2026-11-14 (P1-07: the admin console switches flags) · Owner: Claude (CTO)

Every flag, what it gates, its default, and how to turn it on. Flags are Laravel Pennant, stored in the
database. Turning a flag on in staging or production is logged in `deploy-log.md` with a read-back.

**The register is enforced** (`api/tests/Feature/Platform/FeatureFlagsTest.php`): the rows with a
"Built" chunk are exactly the flags defined in `api/config/prodmee/flags.php`. A flag in code but not
here, or marked built here but not in code, fails the suite.

**Changing a flag** (P1-05): `php artisan feature:set <flag> <on|off> [--company=<id>] [--dry-run]`.
It prints the value before and the value read back after, and records `flag.changed` (company
activity with `--company`, otherwise platform activity). Since P1-07 the admin console does the same
(Admin → Flags for a global flag, a company's page for a company flag), with a fresh second factor,
through the same action (`SwitchFlag`); it also records the change on the platform.

**Scopes.** `global`: one value. `company`: one value per company. `global_company` (CH-012, ruling
H1, P1 = C): one global value, and a company can be **kept out** (its own value off). A company's value
is the global value AND not kept out, so no company is on before the global flag. A company's switch
(console, `feature:set … --company=`) sets and reads back its own setting: on = follows the global
value (no own value), off = kept out; `feature:set` also prints the company's value in effect.

| Flag | Gates | Default | Off-state behaviour | How to turn on | Phase | Built |
|---|---|---|---|---|---|---|
| `mail.outbound` | All outbound email except login codes | On when `APP_ENV=local` (Mailpit); off in every other environment. Stored on first read, so a new deployed environment starts off | Mail is rendered and logged (`mail.suppressed`, recipient HMAC only), not sent. If the flag cannot be read, mail is not sent (fails safe) | `feature:set mail.outbound on` + read-back (admin console in P1-07) | 1 | P1-05 |
| `signup.open` | Writer self sign-up (`POST /auth/signup`, `/auth/signup/verify`, the sign-up page; crew in phase 7) | Off, in every environment (production included). **Staging: on** (Pedram, P4 Clearance P1, 2026-12-06; turned on at run 1's deploy, recorded in `deploy-log.md`) | The sign-up routes answer 404 and the sign-in page shows no sign-up link; writers are made with `writer:create` or by a signed-in person adding the persona | `feature:set signup.open on` + read-back, or the admin console | 4 / 7 | P4 run 1 |
| `content.enabled` | The content marketplace (CH-012, H1–H3): the writer's side (the Content door, Become a writer, sign-up) by the global value; a company's Content (Discover, story pages, offers, requests) by the company's value. Scope `global_company` | Off, in every environment (production included). **Staging: off** (CH-012 H5, recorded in `deploy-log.md`) | The marketplace does not exist for that context: every content route answers 404 (`EnsureContentEnabled`, `content:writers` / `content:company`; `ContentRoutesArchTest`), sign-up is closed and the sign-in page has no link, no Content nav item or door, a writer-only person sees "The Content door is not available yet", content notices are hidden in the bell (not deleted) and not mailed, Sícala offers no content tool and its company prompt has no Content section. Nothing is deleted: on again, everything is as it was. If the flag cannot be read, it is off (fails closed). Admin → Stories and Content lists stay | **A platform admin only**: Admin → Flags (globally, and each company kept out or following), a company's page, or `feature:set content.enabled on\|off [--company=<id>]` + read-back; records `flag.changed` | 4 | CH-012 |
| `sicala.enabled` | Sícala per company (company scope) | On, in every environment | The Sícala launcher and panel are hidden for that company, and its Sícala routes answer `403 sicala_disabled`. Personal conversations are not gated | Owners and admins in Settings → Sícala (`PATCH /company`), or `feature:set sicala.enabled on --company=<id>`; records `flag.changed` | 1 | P1-06 |
| `sicala.show_costs` | Sícala's money amounts for a company's people (company scope; CH-007 F7, Pedram 2026-11-30) | Off, in every environment | The API leaves every Sícala money amount out for that company (status, usage and its calls, the document, auto-fill and transcription estimates, the monthly budget in `GET /company`): omitted on the server by `CostDisplay`, not hidden in the page. Warnings and the usage page show percentages of the month's allowance. `PATCH /company` refuses `aiMonthlyCapUsd` (422). Sícala is never given a figure. Personal conversations keep their amounts (plan P1 = A). The admin console always shows real costs | **A platform admin only**: the admin console (the company's page) or `feature:set sicala.show_costs on --company=<id>`; never `PATCH /company`; records `flag.changed` | 1 | CH-007 |
| `ai.images` | AI character images (OpenAI) | Off | Button hidden | Company setting + key present | 6 | — |
| `realtime` | Reverb websockets | Off | Polling | Env + flag after Reverb service is healthy | 5 | — |
| `mail.notify_cast_crew` | Bulk "notify cast and crew" email | Off | Opens a mail draft instead | Admin console | 2 | — |
