# CH-012 — A flag that hides the content marketplace: plan

Status: **Briefed** by Pedram, 2026-12-08, in "CH-012 — a flag that hides the content marketplace", with rulings H1–H5. That message is
also the deploy "go". Branch `chunk/ch-012-content-flag`, from `main` `cf9304e`. Mode A: a flag, a
permission gate and a security surface. H3's split was not clean (P1); **Pedram chose P1 = C**
(2026-12-08, before building): the company override only switches off. P3 falls away with it.

## What we are building and why

Phase 4's marketplace is built and on staging, but Pedram does not want it visible yet. One flag,
`content.enabled`, off by default everywhere. While it is off, the marketplace does not exist for that
person: no menu item, no pages, no notices, no Sícala tools; the server answers 404, so hiding is not
only cosmetic. Nothing is deleted: turning the flag on brings everything back as it was. A company can also be kept out on
its own after the flag is on (P1 = C); no company is switched on before the global flag.

### PROTOTYPE COVERAGE

| # | Feature | Prototype (`docs/reference/prodmee-6doors_vJul23hh.html`) | As built here |
|---|---|---|---|
| H1 | The flag `content.enabled` (global, with a company override) | **Not in the prototype** (no flags, no console) | A new kind of flag (`global_company`): one global value; a company can be kept out (its own value off). A company's value = global AND not kept out (P1 = C). Switched only by a platform admin: Admin → Flags (global, and each company), a company's page, `feature:set` |
| H2a | Producers without Content | **Not in the prototype** (the prototype always shows Content) | No Content nav item, no Discover, offers or story pages; those routes answer 404; no producer content notices in the bell |
| H2b | Writers without the Content door | **Not in the prototype** | No door switch, no "Become a writer", no sign-up link or page (404), writer routes 404. A writer-only person sees one plain page, "The Content door is not available yet", with sign out |
| H2c | Sícala without content | **Not in the prototype** | No content tools in either door; the company prompt's Content section is left out |
| H2d | No content notices sent | **Not in the prototype** | Mail for a content notice is not sent while off (the queued job checks at run time) |
| H2e | Kept as they are | — | Every row; projects from deals (they show no story link today, `ProjectDetailResource` has no `story_id`, so there is no dead link); Admin → Stories and Content lists |
| H4 | Off and on restores everything | — | A test compares what a producer and a writer see before, while off, and after |

**PROD-DATA RISK: none.** No migration, no row changed or deleted. A flag's value is a Pennant row in
`features`, written only by `feature:set` or the console (H5 writes two such rows on staging, logged
with a read-back).

## Every place the flag is read (inventory)

| Where | Today | With the flag |
|---|---|---|
| **Server gate**: `ContentGate` service (Content domain) | — | `writers(): bool` = the global value; `forCompany(id): bool` = the global value AND the company not kept out (P1 = C); `forNotice(type, aboutCompanyId)`. Fails closed: a flag that cannot be read is off |
| **Middleware** `content` (alias), `EnsureContentEnabled` | — | `content:writers` on the writer routes (`v1.me.writer.*`, `v1.me.stories.*`, `v1.me.requests.*`, `v1.me.offers.*`, `v1.me.content.*`, including the writer's Sícala), `POST /me/writer`, `POST /auth/signup` and `/auth/signup/verify`; `content:company` on the company's `v1.company.content.*` routes (the current company's value). Off → 404 |
| Arch test | — | Every route whose name or path is content's sits behind `content`. One listed exception: `GET /content-lists`, the platform vocabulary of formats and genres, which shows no story, offer or person. The admin's stories and content lists routes are excepted by H2e |
| `SignInOptionsController` | `signup` = `signup.open` | `signup` = `signup.open` **and** `content.enabled` (global) |
| `SignupController` | 404 when `signup.open` is off | Also 404 through the middleware |
| `UserResource` (`GET /me`) | `writer` summary | Adds `contentEnabled` (the global value). `writer` stays as data |
| `CompanyResource` | `sicalaEnabled` | Adds `contentEnabled` (that company's value) |
| `NotificationsController` index, unread count, read-all | every notice | `content_*` notices are left out where `forNotice` is off: writer notices (no company) by the global value, producer notices by their company's value. Read-all leaves the hidden ones unread, so they come back unread |
| Notification preferences | every type | The `content_*` types are left out when content is off for every context of the person (the global value and each of their companies) |
| `SendNotificationMail` (queued) | sends | A `content_*` notice whose gate is off is not mailed (checked when the job runs) |
| `ToolRegistry::usable()` | door + `allowed()` | A tool of the Content domain (a `ContentTool` marker interface) is usable only when the gate is on for its context: the company door by the company's value, the Content door by the global value. Usable is checked when the tools are offered and again at confirm |
| `SystemPrompt` | one company text with a Content section | Two fixed texts: with and without the Content section (each a stable cached prefix); `TurnRunner` picks by the company's value. The writer's prompt is used only behind the writer routes (404 while off) |
| `ContextBuilder` | names no story or offer in the company door | Unchanged; checked by a test |
| Scheduled work | none for content (`routes/console.php`) | Nothing to gate; the queued mail is above |
| Admin console: Flags page, a company's page, `FlagsController`, `SwitchFlag`, `feature:set` | `global` or `company` flags | The new kind `global_company`: the global switch, and per company **Follows global / Kept out** (on removes the company's own value, off stores it). `feature:set content.enabled on\|off [--company=]`; the read-back is the company's effective value |
| **Web** `writerOf`/`useDoors`, `UserMenu` | door by persona | Content door and "Become a writer" only when `user.contentEnabled` |
| Web `NavMenu`, `contentCountsStore` | Content item for internal people | Only when `company.current.contentEnabled`; the counts are not fetched when off |
| Web router guard | `/write*`, `/content*`, `/signup` | Off → home (the catch-all's behaviour). A writer-only person (no company) with content off → `/unavailable`: "The Content door is not available yet", with sign out |
| Web `LoginPage` | sign-up link from `options.signup` | Unchanged (the server combines both flags) |
| Web `SicalaPanel`/`AppShell` | Content door Sícala | Follows the door (not shown when the door is not shown) |

## Plan questions

**P1 — H3, the company override. The split is not fully clean. Ruled: C (Pedram, 2026-12-08).** With the global flag off and one
company on, that company's people get Discover, story pages, requests and offers. But every writer is
behind the global flag: a writer cannot see the requests or offers, cannot answer them, and gets no
notice. The company's requests and offers wait unanswered until the global flag goes on. The other
direction is clean: with the global flag on and a company off, that company simply has no Content.
- **A) As ruled, recorded.** The company gets the whole producer side; its requests and offers are saved
  and reach the writers when the global flag goes on (their notices are kept, hidden, and appear then).
  The company's pages say nothing about it.
- **B) Read-only pilot.** The company with its own "on" sees Discover and story pages, but requesting
  access and making offers answer 409 `content_writers_closed` while the global flag is off, with a
  plain line on the story page ("Writers are not on Prodmee yet: requests and offers open later").
- **C) The override only switches off.** `content.enabled` = global AND the company's own value (a
  company can be kept out after launch; no pilot before it). Simplest, and nothing waits unanswered.

Recommendation: **B**. It keeps the pilot H3 asks for and never leaves a producer waiting on a writer who
cannot see the request.

**P2 — `GET /content-lists`** stays outside the gate (formats and genres, the platform's vocabulary; the
admin console and the writer's editor read it). Recommendation: yes, listed in the arch test.

**P3 — falls away with P1 = C:** a company's switch has two states, Follows global (no own value) and
Kept out (own value off).

## Sub-steps (each green on its own)

1. API: the flag kind, `ContentGate`, the middleware on every content route, the arch test, `GET /me`
   and the company's `contentEnabled`, sign-in options. Tests turn the flag on where content is tested
   (one `contentOn()` helper in `tests/Content.php`).
2. API: notices (list, count, read-all, preferences, mail), Sícala (tools, prompt), the console and
   `feature:set`.
3. Web: doors, menu, nav, counts, router, the unavailable page, the console's three-state switch. EN and
   ES.
4. e2e: the seed turns `content.enabled` on (the e2e database only); `content-flag.spec.ts` turns it off,
   checks a producer and a writer-only person (desktop English, phone Spanish shots), turns it on and
   checks everything is back.

## Tests and break-reverts

- `ContentFlagTest`: every content route 404 while off, for a writer and a producer; a company kept out while the global flag is on
  (P1 = C); sign-up 404 and `options.signup` false; `GET /me` and the company carry the values.
- `ContentRoutesArchTest`: every content route has the middleware (exception: P2).
- Notices: hidden while off (both kinds), back when on; mail not sent while off.
- Sícala: no content tool offered while off in either door; refused at confirm when the flag went off
  after the card; the company prompt without the Content section.
- H4 `ContentFlagRoundTripTest`: what a producer and a writer get from their endpoints, on → off → on,
  identical before and after.
- Console and `feature:set`: global on and off; a company kept out and back to follows global, with read-back and `flag.changed`.
- Web: `useDoors`, `NavMenu`, the router guard, the unavailable page (axe), the console switch.
- **Break-reverts:** BR1 a route reachable while off (the middleware removed from one route); BR2 a
  content tool offered while off (the registry's check removed); BR3 a notice shown while off (the
  filter removed); BR4 the gate failing open (a read error answered "on").

## New translation keys (EN, ES)

`content.unavailable.title`, `content.unavailable.text`, `admin.flags.followsGlobal`,
`admin.flags.keptOut` (and whatever the console's existing flag rows need for the new kind).

## Docs

`feature-flags.md` (the row and the new kind), `05-SECURITY.md` (the gate), `DESIGN-SYSTEM.md` §12 (the
unavailable page, the three-state switch), change log, tenancy.md if a new cross-company read appears (none
planned: the gate reads the platform's `features` table, as the console already does).

## Deploy-log entry (draft)

`staging — 2026-12-08 — PENDING (CH-012: the content flag)`: no migration; after the deploy
`feature:set content.enabled off` (read back), `feature:set signup.open off` (read back; on since P4 run 1
by ruling P1, off now by H5); smoke checks.
