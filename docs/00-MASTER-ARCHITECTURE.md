# 00 — Master Architecture

Status: Draft v1.6 · 2026-11-24 (re-read at the phase 2 close; §9 Sícala as built in phase 2) · v1.5 · 2026-11-15 (phase 2 re-read; A14: staging is its own phase; Slate as built in P2-01) · was v1.4 2026-11-14 (§6–8 as built in P1-07) · Owner: Claude (CTO / architect) · Decision-maker: Pedram

This document is the technical foundation for the new Prodmee platform. It describes the system
we are building to its final shape (the vJul23 prototype), even though we build it one phase at a
time. "Design for final, build for active."

---

## 1. What we are building

One platform, three doors, shared data:

| Door | Who uses it | What it does |
|---|---|---|
| **Slate** (producer door) | Production companies and their teams | Development slate, project depth (budget, packaging, pre-production, production, post, delivery), sales pipeline, client showcases, greenlight committee, Content marketplace (discover stories, make offers), Executive Producer (script breakdown and booking) |
| **Content** (writer door) | Writers and creators | Publish stories, control which documents are public or gated, answer access requests, negotiate offers |
| **Crew** (crew door) | Film and TV crew | Professional profile, availability, job postings, applications, invitations |

Shared across all doors: one account and login, a public profile, the social feed, connections,
direct messages, notifications, and the Sícala AI assistant.

The two sides of every marketplace are **one record**. A writer's story and the producer's offer on
it are the same rows seen from two doors. A producer's job posting and a crew member's application
are the same rows seen from two doors. This is the main thing the prototype could not do (it seeded
each side separately and passed data between iframes).

## 2. Constraints and assumptions

- **Multi-company SaaS.** Many production companies use the platform, each with its own data, team,
  branding ("Powered by Prodmee") and settings. Writers and crew are platform users, not company users.
- **Fresh deployment.** A new AWS environment and a new database. The old platform
  (`content.prodmee`) keeps running unchanged during the whole build.
- **Full build first, import last.** The old platform's data is imported once, at the end, just
  before cutover. See `MIGRATION-PLAN.md`.
- **Languages.** UI in English and Spanish from day one. Portuguese and French are added with the
  Executive Producer module (the prototype supports four). AI replies in the user's language.
- **Scale targets (assumptions, revisit at each phase):** 50 companies, 2,000 producer-side users,
  20,000 writers and crew, 10,000 stories, up to 15,000 applicants on a single job posting, 100
  concurrent Sícala conversations. Nothing here needs more than one Postgres primary.

## 3. Stack

| Layer | Choice | Why |
|---|---|---|
| Backend | **Laravel 13, PHP 8.4** | Same as the current production build, so proven code ports with little change. Ported code still needs new Pest tests on Postgres and must pass Larastan: the old code has PHPUnit tests on SQLite and no static analysis (P0-01 inventory, premise 1). Mature queues, policies, mail, notifications, broadcasting. |
| Database | **PostgreSQL 16** (RDS) | Relational data with strong integrity needs (deals, votes, money). JSONB for AI outputs and flexible forms. Full-text search for stories and the crew directory without a separate search service. |
| Cache, locks, queues, realtime fan-out | **Redis 7** (ElastiCache) + **Laravel Horizon** | One service for queues, cache, rate limits and broadcast pub/sub. Horizon gives a dashboard for failed and slow jobs. |
| Realtime | **Laravel Reverb** (WebSockets) | Self-hosted, first-party Laravel. Needed for DMs, notifications and live negotiation threads. Added in the Social phase; earlier phases poll. |
| Files | **S3** private buckets, presigned upload and download | Bytes never pass through the API servers. The pattern is proven in the current build, but buckets, CORS and IAM are set up again in the new AWS account (P0-03). |
| Email | **SES** | Proven in the current build, but the new AWS account needs its own domain identity and DKIM, and a new request to leave the SES sandbox (lead time before staging email works). Every outbound mail is behind a flag, default off. |
| AI | **Anthropic API**, Claude models, native tool use, streaming | Sícala, document auto-fill and script breakdowns. Model chosen per company. |
| Frontend | **Vue 3 + TypeScript + Vite**, Vue Router, Pinia, vue-i18n | Same framework as the current build. TypeScript because the app grows from 20 files to several hundred; types catch mistakes Claude Code would otherwise make across modules. |
| API contract | **OpenAPI** generated from Laravel (Scramble), TypeScript client generated from it | Backend and frontend can never silently disagree about a field name or shape. |
| Feature flags | **Laravel Pennant** | Server-side flags, stored in the database, readable by the frontend. |
| Tests | **Pest** (on Postgres), **Vitest**, **Playwright** | Tests run on the production database engine from day one (Catalyst lesson). |
| Infrastructure | **Terraform**, AWS ECS Fargate, RDS, ElastiCache, S3, CloudFront, SES, Route 53, ACM, Secrets Manager | Same AWS services as the current build, but a new design in P0-03, not an extension: the old Terraform uses the default VPC, has no remote state, no Redis, and keeps secret values in state (P0-01 inventory, premise 3). |
| CI/CD | **GitHub Actions** | Tests and gates on every push; deploys are separate, manual, and logged. |

Rejected alternatives:
- **Separate microservices per door.** More deploys, duplicated auth, and cross-door features (a deal
  that creates a project) become distributed transactions. One modular application is simpler and
  enough for the scale above.
- **Separate database per company.** Strong isolation but makes cross-company features (the
  marketplace, the crew directory, co-productions) very hard, and multiplies migrations. A shared
  database with enforced company scoping is the standard choice for this kind of SaaS.
- **Next.js / React.** Would mean rewriting the existing Vue code and its design for no product gain.
- **A separate search engine (OpenSearch, Meilisearch).** Postgres full-text and trigram indexes handle
  the scale targets. Revisit if the crew directory or story search needs typo-tolerant ranking.

## 4. Repository layout

One repository, `prodmee-platform`, with the backend and frontend side by side.

```
prodmee-platform/
  CLAUDE.md                 Claude Code reads this first, every session
  api/                      Laravel application
    app/
      Domain/               One folder per domain (see §5)
        Identity/ Tenancy/ Slate/ ProjectDepth/ Greenlight/ Content/
        Social/ Sicala/ ExecutiveProducer/ Crew/ Platform/
      Http/                 Thin controllers, requests, resources, per domain
    database/migrations/    Schema only, never data (STANDARDS)
    app/Console/Commands/   Data changes, imports, backfills
    tests/
  web/                      Vue application
    src/
      doors/slate/ doors/content/ doors/crew/
      shared/               layout, design system, feed, messages, profile, Sícala panel
      api/                  generated client
      i18n/                 en, es (pt, fr later)
  infra/                    Terraform
  docs/                     specs, process, reviews, runbooks (see KB-INDEX.md)
  docker-compose.yml        local stack
  .github/workflows/
```

Why one repository: almost every feature changes the API and the UI together. One repository means
one branch, one review, one CI run, and one Claude Code session that can see both sides.

Why domains inside one application: each domain owns its models, policies, services and Sícala tools,
and talks to other domains through small service interfaces, not by reaching into their tables. This
keeps the code organized like separate services without the cost of running them separately.

## 5. Domains

| Domain | Owns | Phase |
|---|---|---|
| **Identity** | Accounts, login codes, sessions and tokens, public profiles, credits, personas | 1 |
| **Tenancy** | Companies, memberships and roles, invitations, branding, company settings | 1 |
| **Platform** | Files, notifications, activity log, feature flags, usage and cost, audit | 1 |
| **Sicala** | Conversations, tool registry, model routing, streaming, usage | 1 (core), each phase adds tools |
| **Slate** | Projects, stages, access, checklist, comments, links, buyers, pitches, share links, showcases | 2 |
| **ProjectDepth** | Budget plan, talent shortlist, pre-production, production docs, distribution, post and delivery, decks, media | 2 |
| **Greenlight** | Pipeline, intake, approvers, committee, votes, quadrants, document checklist, log | 3 |
| **Content** | Writer profiles, stories, story documents and gating, access requests, offers, negotiation, deal-to-project | 4 |
| **Social** | Posts, likes, comments, reposts, connections, follows, conversations, messages | 5 |
| **ExecutiveProducer** | Scripts, breakdowns, booking slots and candidates, cast table, job postings, applicants, per-user tab permissions | 6 |
| **Crew** | Crew profiles, availability, applications from the crew side, invitations, crew directory | 7 |

See `PHASES.md` for what each phase delivers.

**As built in P2-01 (Slate):** projects, the stage board, checklist, comments and links, and a
company's own formats and genres, in `App\Domain\Slate`. Which projects a person sees is one rule
(`Slate\Services\ProjectAccess`), so P2-02 narrows it to per-project access without changing its
callers. A stage move is one action whose `UPDATE … WHERE stage = :from` decides, in the database,
which of two simultaneous moves wins.

## 6. Tenancy model

**Shared database, company-scoped rows.**

- Every company-owned table has a non-null `company_id`.
- The API request carries the active company (`X-Company` header, chosen in the company switcher).
  Middleware checks that the user is a member of that company and sets it as the current tenant.
- Company-owned models use a `BelongsToCompany` trait that adds a global query scope. Any query
  without a current company fails closed (throws), rather than returning every company's rows.
- **Platform-level** tables have no `company_id` and are shared on purpose: users, profiles, writer
  stories, crew profiles, posts, conversations. Access to them is governed by policies, not by tenancy.
- A few company-owned rows are deliberately readable outside the company through a named
  cross-tenant route: open job postings (read by crew), offers (read by the writer they are made to),
  access requests (read by the story's writer).
- **Cross-tenant routes** (where one company's user reads another company's or a platform user's
  data) are listed in `docs/security/tenancy.md` and each has a test. Examples: a producer reading a
  writer's public story; a writer reading offers from several companies; a co-production partner
  company seeing a shared project.
- **Co-productions:** a project has one owning company and can be shared with partner companies
  (`project_companies`). Partner access is explicit and read-only unless granted.

Why fail closed: the worst bug in a multi-company product is one company seeing another's data. A
missing scope must cause an error in development and tests, never a silent leak in production.

## 7. Identity, personas and doors

One **account** (`users`) per person, identified by email. On top of it, independent **personas**:

| Persona | Stored in | Unlocks |
|---|---|---|
| Company member | `company_user` (role per company) | Slate door for that company |
| Writer | `writer_profiles` | Content door |
| Crew | `crew_profiles` | Crew door |
| Platform admin | `users.platform_role` | Prodmee's own admin tools |

A person can hold several personas: a producer who also writes, a DP who also produces. The door
switcher shows only the doors a person has. Everyone has one shared **public profile** (name,
photo, headline, roles, languages, locations, skills, links, credits) used by the feed, messages and
mini profile cards.

**Company roles:** `owner`, `admin`, `member`, `external` (co-producer or collaborator invited to
specific projects). Greenlight committee membership and approver designation are separate flags,
not roles, because they apply per company and per stage.

**Login:** passwordless email code (6 digits, 10 minutes, single use, invite-gated for company
members, open sign-up for writers and crew behind a flag). Ported from the current build. Sanctum
bearer tokens for the SPA.

Why personas instead of one role column: the current `users.role` (admin, member, external) cannot
say "admin at company A, external at company B, and also a writer". Separating account, membership
and persona makes each door's permissions independent and testable.

## 8. Authorization

Three layers, each enforced on the server:

1. **Tenancy** (§6): which company's rows exist for this request at all.
2. **Policies:** one Laravel policy per model. Every controller action and every Sícala tool calls a
   policy. No inline `if ($user->role === ...)` checks in controllers.
3. **Resource-level grants:** project access (`project_members`), Executive Producer tab permissions
   per user, story document gating (public, gated, granted to a company), co-production sharing.

Every gate has negative tests ("eligible in every way but one", STANDARDS) and break-revert evidence.

**As built in P1-07 (§6–8):**
- **Platform admin:** `users.platform_role = admin` on an active account, read on every request;
  a second factor (TOTP) bound to the sign-in token, 12 hours, step-up after 15 minutes for
  sensitive actions (05-SECURITY). The console is `App\Domain\Admin` (HTTP only), reaching the
  other domains through their `Services`.
- **The console's reads across companies** are the X7a–X7e rows of tenancy.md (member counts and
  owners, a user's memberships, the last-owner check, usage per company and model); its writes
  into a company use setter S6. About a company, never into it (`AdminArchTest`).
- **Account security for everyone:** signed-in devices and signing them out; leaving a company,
  except as its last owner.

## 9. Sícala (AI assistant)

Rebuilt as a platform service, not a single prompt.

- **Native tool use.** Each domain registers its Sícala tools (for example `slate.move_stage`,
  `greenlight.cast_vote`, `content.make_offer`). A tool is a PHP class with a JSON schema, a policy
  check and a handler. The model calls tools; the server runs them as the current user. The prototype's
  56 actions become tools, grouped by domain.
- **Context by retrieval, not dumping.** Instead of pasting every project into the prompt (current
  build), Sícala gets a short context (who the user is, which door, which company, what is on screen)
  and read tools (`slate.search_projects`, `slate.get_project`) to fetch what it needs. This keeps
  prompts small, cheap and within limits as data grows.
- **Per-door assistants.** Producer, writer and crew doors get different system prompts and tool sets.
  A writer's Sícala cannot see company data.
- **Streaming** replies to the browser (Server-Sent Events), so long answers appear progressively.
- **Stored conversations** (`ai_conversations`, `ai_messages`), so history survives reloads and devices.
- **Model per company** (company setting), with a price table per model for cost tracking, and a
  monthly usage cap per company.
- **Attachments:** PDFs and images go to S3 first; Sícala reads them by reference.
- **Confirmations:** destructive or outward-facing tools (delete, send email, make or accept an offer,
  cast a final vote) return a proposed action that the user confirms in the UI before it runs.

Why: the current approach (all data in the prompt, JSON parsed from text, 1,000 max tokens, a 60
second blocking call) works for 10 actions and 5 projects. It breaks at 56 actions, six domains and
real data volumes, and it cannot safely act across doors.

**Context or tool (the rule, P1-06 C6).** Small, stable facts go in the context message of every
request: who the person is, their companies and role, the door, the screen, the date. A tool is for
data that is large, changes, or needs its own permission check (a team list, a profile, a project).

As built (P1-06):
- **One door to a model.** `App\Domain\Sicala` is the only code that talks to an AI provider
  (`SicalaArchTest`). It uses Anthropic's official PHP SDK behind a `ModelProvider` interface. A
  scripted `FakeProvider` serves every automated test and the e2e suite.
- **Four tools**, each in its owning domain and registered with the `sicala.tools` tag:
  - read: `get_my_profile`, `list_team_members`;
  - write (proposed, run on confirm): `update_my_profile`, `invite_member`.

  Each calls the route's own policy, request rules and action, as the person, inside the current
  company. `invite_member` never proposes an owner.
- **Proposals.** A write is stored with frozen arguments and shown as a card. Confirm runs exactly
  those arguments, once, after the policy and validation are checked again. Reject, a new message
  or 30 minutes close it. Every transition is in the activity log, with the tool name only.
- **The prompt.** A fixed system prompt and the tools are one cached prefix. The context is a
  server-built system message each turn. Tool results reach the model as JSON inside
  `tool_result` blocks: data, never instructions.
- **Streaming** is Server-Sent Events from our own writer, with `ignore_user_abort`, keep-alives,
  and each step stored as it ends. The stream's body re-enters the verified company (tenancy setter
  S5).
- **Models:** Sonnet 5.5 by default; Opus 5.5 and Haiku 5.5 per company. Titles are written by
  Haiku 5.5.
- **Spending:** usage and cost per call, a monthly cap per company ($50) and per person ($5), a
  warning at 80%, and 10 messages a minute and 200 a day per person. A company's own key is
  optional.

As built in phase 2 (P2-01, P2-03, P2-06; closed 2026-11-24):
- **24 tools.** Read (5): `get_my_profile`, `list_team_members`, `search_projects`, `get_project`,
  `open_page` (a button to a page from a fixed list, never a URL from data). Write (19, each a
  proposal): `update_my_profile`, `invite_member`; projects: `create_project`, `update_project`,
  `move_project_stage`, `set_checklist_item`, `add_project_comment`, `add_project_link`,
  `add_project_people`, `remove_project_person`, `set_project_cover`; files: `place_file`; sales and
  depth: `add_buyer`, `create_pitch`, `update_pitch_status`, `add_budget_line`,
  `add_talent_candidate` (always "AI suggestion, verify" at Potential; names are suggested in text,
  added only when asked), `set_talent_status`, `add_distribution_contact`. Each uses its route's
  rules, policy and action; a partner with edit writes through setter S7, never pitches, buyers,
  budget or distribution.
- **Checked twice.** A write tool's `authorize()` runs before the card is shown and again at
  confirm, so a call the person may not make never becomes a card, and access lost in between
  refuses the confirm.
- **Stored cards.** The card (`summary`) is rendered once by the server and stored with the run, so
  a reopened conversation shows "old → new" as proposed; its rows are put in one fixed order at
  every render (`CardOrder`; jsonb keeps no key order).
- **Whole-document reading.** The worker reads PDFs with poppler (argument list, empty environment,
  timeout, memory and output caps). A PDF with text is read whole as text, past the page limit
  (400,000 characters a document, 500,000 a turn), with the cost shown first for a large read; a
  pitch deck is always read as pages; a scanned PDF is transcribed by AI in 12-page batches on
  request, after its cost is shown, and marked "Transcribed by AI". Usage rows name the document.
- **Chat files.** Files dropped into a company conversation (`sicala_attachment`,
  `sicala_conversation_files`) are seen only by its owner, read with the message they come with,
  filed into a project by `place_file` (copied and verified; processed again for a partner's shared
  project), and removed after 30 days if never filed. Each turn's context lists the unfiled ones as
  `filesToFile` (name and id), never as what Sícala can read.
- **Evidence.** Recorded replies in every automated test; the live-ai group (14 tests) run by Pedram
  on the real service, 14 of 14 at `2b08634`.

As built in phase 3 (P3, Greenlight): **40 tools.** Two reads (`get_greenlight`, `list_greenlights`)
and fourteen proposals (start, intake, manager, approver add or remove, submit, cast vote, close vote,
quadrant score, check-list item, send, needs development, reopen, reconsider, note). Each uses the
route's rule (`GreenlightAccess`, the stage's pool) before the card and at confirm; a vote, a close and
a final decision are always confirmed by the person. Sícala's core is unchanged.

## 10. Background work

Laravel queues on Redis, run by Horizon in a separate worker service.

Queued: script text extraction and chunked AI breakdowns, PDF cover generation, document auto-fill,
email sending, notification fan-out, usage aggregation, the legacy import. Anything over about two
seconds or calling an external service in bulk goes to a queue. The UI shows job progress.

As built (P1-05):
- **Horizon** runs the queues in the image's `worker` role, with three supervisors:
  - `critical`: sign-in codes;
  - `default`: invitations and notification mail;
  - `images`: image processing, one process, 256 MB, 80 s timeout.

  Every timeout stays below the Redis `retry_after` (90 s). Failed jobs go to `failed_jobs`. The
  dashboard is not exposed (its routes are removed; TD-034).
- **The scheduler** is its own role (`scheduler`, `schedule:work`). Every scheduled command runs on
  one server and without overlap:
  - `files:prune` 03:10, `auth:prune` 03:20, `notifications:prune` 03:30, `jobs:prune-failed` 03:40;
  - `scheduler:heartbeat` every minute, which proves a command runs once with two schedulers;
  - `sicala:prune` 03:50;
  - `tasks:due-tomorrow` hourly (CH-010 K5): the "due tomorrow" notice, once per task and due date
    (`tasks.due_notice_sent_on`), from 08:00 the day before in the assignee's time zone (UTC when
    they have none); idempotent: a rerun in the same hour or later that day sends nothing again.
- **Flags:** a worker reads flags fresh for every job (`Queue::before` flushes Pennant's cache).

## 11. Files

- Two tables, one implementation (P1-04, P1 = A): `company_files` (company-owned, fail-closed scope)
  and `user_files` (owned by a person). Each file belongs to a `collection` (profile photo, company
  logo; later cover, script, bible, budget, deck, dailies, ...) that fixes its allowed types, size,
  pixel limits and variants (`config/prodmee/files.php`).
- Upload (P1-04, P2 = A): the API issues a **presigned POST policy** bound to a server-built key, the
  declared type and a size range (a presigned PUT signs only the host and enforces neither). The
  browser posts the file straight to S3. The API then **confirms** it: the object exists, its size
  is within the limit, and its first bytes are the declared format. Images are processed in the
  worker (below); the file becomes `ready` and the owning domain attaches it.
- Download: short-lived presigned GET URLs, generated after a policy check, with the response type
  and disposition forced. Image URLs are signed from the start of a 5-minute window (valid 15
  minutes), so the browser can cache them (P6 = A).
- Images (P1-04, P3 = A): the worker checks the header's pixel and side limits before decoding,
  applies the EXIF orientation, writes 512px and 128px WebP variants with GD, and deletes the
  original. Nothing of the uploaded file is served.
- Processing (PDF text, page images, cover cropping) runs in the worker, which has Poppler installed.
  This replaces the prototype's in-browser PDF.js work.
- Uploaded files are checked by type and size limits per collection; S3 keys never contain user
  input. Virus scanning arrives with the first document collection (TD-028).
- Clean-up: `files:prune` removes the objects of expired uploads and of soft-deleted files after
  their retention period, never a referenced file (P1-04 C2; scheduling TD-026).

## 12. Notifications and activity

- `notifications`: one row per recipient per event (offer received, vote needed, access requested,
  application received, message). Shown in the app; email delivery per user preference and behind flags.
  As built (P1-05):
  - written after the action commits, never to the person who acted;
  - in-app and email are chosen per type (`notification_preferences`), and email is sent from the
    `default` queue in the recipient's language;
  - the web bell polls the unread count every 30 s while the page is visible.
- Activity: an append-only audit of important actions (who changed a stage, who voted, who
  granted access, who accepted a deal). Greenlight and deal histories read from it. As built
  (P1-05) it is split by the C-or-P rule into `company_activity`, `account_activity` and
  `platform_activity`. The database refuses changes (triggers), and one recorder writes rows inside
  the action's transaction. Owners and admins read company activity; each person reads their own
  sign-in history.
- The social feed is separate (`posts`) and is user content, but system announcements such as
  "Greenlit" are posts authored by the company.
- **As built in P3 (P10 = A):** a pipeline's decision log is its own append-only table,
  `greenlight_events`, read by everyone who views the pipeline (committee members and approvers
  included); every greenlight action also writes `company_activity` for the owners' audit. No feed
  posts yet (P1 = A, TD-076): the same moments are notifications (`greenlight_vote_needed`,
  `greenlight_decided`, `greenlight_needs_development`, `greenlight_approver_named`,
  `greenlight_committee_added`).

## 13. Realtime

Phases 1 to 4 poll for new notifications every 30 seconds. Phase 5 (Social) adds Reverb for DMs,
notifications and live offer threads, with private channels authorized by the same policies.

## 14. Infrastructure

New AWS environment, separate from the old platform, designed from scratch in P0-03 (dedicated VPC,
remote state with locking, no secret values in Terraform state). The old Terraform is reference only.

| Component | Service | Notes |
|---|---|---|
| Web app | S3 + CloudFront | Static Vue build |
| API | ECS Fargate service `api` | Behind an ALB; on staging an internal ALB reached through a CloudFront VPC origin (no domain yet; STAGING-plan) |
| Workers | ECS Fargate service `worker` (Horizon) | Separate scaling from the API |
| Realtime | ECS Fargate service `reverb` | From phase 5 |
| Scheduler | ECS Fargate service `scheduler` | One always-on task running `schedule:work` (Staging Q11, 2026-11-27); each task on one server only |
| Database | RDS PostgreSQL 16 | Automated backups, point-in-time recovery, deletion protection |
| Cache and queues | ElastiCache Redis | |
| Files | S3 (private, versioning on) | CORS for presigned uploads |
| Email | Postmark (SMTP) first, or SES: a Terraform choice (`mail_provider`, LEGACY-02) | The sender domain verified (DKIM); Postmark account approval or SES production access before launch |
| Secrets | Secrets Manager | APP_KEY, DB, Anthropic key. Never edited by tooling |
| DNS and TLS | Route 53, ACM | |
| Logs and errors | CloudWatch Logs; error tracking service decided in `services.md` | |

**Environments:** local (Docker Compose with Postgres, Redis, SeaweedFS for S3, Mailpit), CI,
**staging** (same shape as production, smaller), **production**. Every deploy goes to staging first.
Staging is created by its own **Staging phase**, started when Pedram says and before phase 5 at the
latest (decision A14, superseding A13's "end of phase 2"); until then the production image is built
and smoke-tested in CI on every push (P0-03).

**Deploys** are a separate, deliberate step: a push never deploys production. Staging deploys are
triggered manually from CI; production deploys follow a runbook and are recorded in `deploy-log.md`.
**Production** (PROD-COMPOSE-01, ruling C1, 2026-12-10) runs with Docker Compose on one server operated
by Pedram's colleague (`deploy/compose`, `docs/runbooks/deploy-compose.md`): two public images built by
GitHub Actions (`publish-images`: the API image and a web image, nginx serving the app and proxying `/api/`
as CloudFront does), PostgreSQL 16 and Valkey containers, his Traefik for HTTPS, files in S3 in his
account through a limited access key, secrets in one env file on the server, nightly encrypted dumps to
S3, every deploy by hand. What it gives up against the AWS path: TD-119–124.
**The AWS path, not in use** (LEGACY-02, 2026-12-10) is `infra/terraform/production`, the staging design copied with
every account value a variable; it is built and operated by Pedram's colleague in his own account
(ruling R7) from `docs/runbooks/deploy-cutover.md`. It adds: the application database user (TD-100),
14-day backups with deletion protection, an alarm email and a `/api/v1/health` check (TD-101), a
private handover bucket for the export, a read-only policy on the old bucket for the copy, and a basic WAF
on CloudFront (B5). Production deploys are done by hand by the colleague (B4); no GitHub role reaches his
account.

## 15. Security and privacy

Details in `05-SECURITY.md`. Headlines: fail-closed tenancy; policies everywhere; rate limits on login
and AI; encrypted secrets; audit log; a personal-data map (`docs/security/pii-map.md`) with a test that
fails when a new personal-data column is not registered; account erasure; GDPR-style export; CSP on the
web app; no secrets in the browser; AI tools run with the user's permissions, never more.

## 16. Migration from the old platform

The old platform stays live and untouched during the build. At the end, a one-shot import command reads
a restored snapshot of the old database (never the live one), maps it into the new model under one
company, copies S3 files, and reports counts that must match the old system. Share and showcase tokens
are carried over so existing links keep working. Users sign in again after cutover. Full plan, rollback
and cutover steps: `MIGRATION-PLAN.md`.

## 17. Decision log

| # | Decision | Reason | Alternatives rejected |
|---|---|---|---|
| A1 | New repository and new deployment; port proven code | The data model changes at its root (tenancy, personas); evolving in place would mean a risky live migration at every step | In-place evolution of the current repos |
| A2 | Monorepo with `api/` and `web/` | Features span both; one review and CI per change | Two repos |
| A3 | Modular monolith by domain | Simple to run, clear ownership, scale is modest | Microservices |
| A4 | Shared DB, company-scoped rows, fail closed | Marketplace and co-productions need cross-company queries | DB per company, schema per company |
| A5 | Account + personas + company memberships | One person, many roles across doors and companies | Single role column |
| A6 | Sícala on native tool use with per-domain tools and retrieval | Scales to 56+ actions and real data; safer | Current prompt-dump approach |
| A7 | Postgres for search | Enough for target scale; one less service | OpenSearch, Meilisearch |
| A8 | Redis + Horizon for queues | One service for queue, cache and broadcast | SQS + separate cache |
| A9 | TypeScript and a generated API client | Prevents shape drift across hundreds of files | Plain JS |
| A10 | UUIDv7 primary keys | Safe to expose in URLs, ordered for indexes, no ID clashes during import | Auto-increment integers |
| A11 | Tests on Postgres from day one | SQLite hid real failures on Catalyst | SQLite in CI |
| A12 | Import at the end of the full build | The old platform is never disturbed; the import is tested against the final schema | Import after the foundation phase |
| A13 | No AWS until the end of phase 2 (Pedram, 2026-11-12). Phases 0–2 are proven locally and in CI; the Staging chunk (last of phase 2) builds staging before phase 3, long before phase 8 | An idle environment costs money every month while there is one developer and nothing to show. **Accepted risk:** deployment surprises (networking, IAM, secrets, load balancer) are found later. **Mitigation:** the production image is built and smoke-tested in CI on every push against real Postgres, Redis and S3 stand-ins (P0-03); SES and the AWS account are opened weeks ahead (`services.md`) | Staging in phase 0 (as first planned) |
| A14 | **No staging in phase 2** (Pedram, 2026-11-15). Staging becomes its own phase, started when Pedram says and before phase 5 at the latest. Supersedes A13's "Staging chunk at the end of phase 2"; phase 2's exit is "proven locally and in CI" | Phase 2 is six feature chunks; an environment would idle while they are built. **Accepted risk:** twelve staging-triggered tech-debt rows wait (TD-004, 007, 009, 010, 013, 016, 019, 023, 027, 037, 045, 046), and nothing has run on real infrastructure. **Mitigation:** the image job (the production image built and smoke-tested on every push against real Postgres, Redis and S3 stand-ins, P0-03) | Staging as the last chunk of phase 2 (A13) |
