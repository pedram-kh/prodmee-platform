# Feature flags

Status: v1.3 · 2026-11-14 (P1-07: the admin console switches flags) · Owner: Claude (CTO)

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

| Flag | Gates | Default | Off-state behaviour | How to turn on | Phase | Built |
|---|---|---|---|---|---|---|
| `mail.outbound` | All outbound email except login codes | On when `APP_ENV=local` (Mailpit); off in every other environment. Stored on first read, so a new deployed environment starts off | Mail is rendered and logged (`mail.suppressed`, recipient HMAC only), not sent. If the flag cannot be read, mail is not sent (fails safe) | `feature:set mail.outbound on` + read-back (admin console in P1-07) | 1 | P1-05 |
| `signup.open` | Writer and crew self sign-up | Off | Invitation only | Admin console | 4 / 7 | — |
| `sicala.enabled` | Sícala per company (company scope) | On, in every environment | The Sícala launcher and panel are hidden for that company, and its Sícala routes answer `403 sicala_disabled`. Personal conversations are not gated | Owners and admins in Settings → Sícala (`PATCH /company`), or `feature:set sicala.enabled on --company=<id>`; records `flag.changed` | 1 | P1-06 |
| `ai.images` | AI character images (OpenAI) | Off | Button hidden | Company setting + key present | 6 | — |
| `realtime` | Reverb websockets | Off | Polling | Env + flag after Reverb service is healthy | 5 | — |
| `mail.notify_cast_crew` | Bulk "notify cast and crew" email | Off | Opens a mail draft instead | Admin console | 2 | — |
