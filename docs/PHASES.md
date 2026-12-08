# Phases

Status: Draft v1.9 · 2026-12-08 (phase 4 closed, pending Pedram's short look) · v1.8 · 2026-12-06 (the Staging phase closed, ruling S1; phase 4 next, S2) · v1.7 · 2026-11-29 (TD-004, 007, 009, 027 closed; TD-010 and TD-013 open) · v1.6 · 2026-11-29 (docs catch-up: the Staging phase as built; no SES, sixteen rows reviewed) · v1.5 · 2026-11-24 (phase 3: one run in two parts, one walk; Pedram's rule) · v1.4 · 2026-11-18 (P2-06: whole-document reading, Pedram's ruling) · v1.3 2026-11-18 (P2-06 gains reading long documents, from P2-03's walk) · v1.2 2026-11-15 (phase 2 in six chunks; staging becomes its own phase, decision A14) · Owner: Claude (CTO) · Decision-maker: Pedram

The build is split into nine phases, plus a **Staging** phase started when Pedram says, before phase 5
at the latest (decision A14, which supersedes A13). Only the phase named in `ACTIVE-PHASE.md` is
built; the others are reference. Every phase ends with something complete and **proven locally and in
CI**; once staging exists, each later phase is also shown **on staging**. Production is created in
phase 8, when the old platform's data is imported and users move over.

Reference prototypes: `docs/reference/prodmee-slate-content-crew-ep_vJul23l.html` and, since 2026-12-01,
`docs/reference/prodmee-6doors_vJul23hh.html` ("One platform · six doors"). Only its Tasks and Calendar are
taken so far, into the Slate door (CH-010, before phase 4); the Casting Director, Talent and Managers & Agents
doors, casting reports and double-approval bookings are not planned and need their own rulings.

Order rule: each phase only depends on phases before it. Inside a phase, work is split into numbered
chunks (`P<phase>-<nn>`, for example `P1-04`), each following the loop in `PROCESS.md`.

---

## Phase 0 — Setup

**Goal:** an empty but real platform before any feature code: repository, local stack, CI gates, and
the production image built and smoke-tested in CI. No cloud environment yet (decisions A13, A14).

- Repository `prodmee-platform` with `api/`, `web/`, `infra/`, `docs/`, `CLAUDE.md` (P0-01)
- Local stack in Docker Compose: Postgres 16, Redis, SeaweedFS (S3), Mailpit (P0-01, P0-02)
- CI on GitHub Actions: backend tests on Postgres, static analysis (Larastan), formatting (Pint),
  frontend typecheck, lint, unit tests, i18n key parity, OpenAPI spec and client up to date (P0-02)
- The API production image (multi-stage, no dev packages, non-root) and the web production build,
  smoke-tested in CI against throwaway services on every push; liveness route `/api/v1/live` (P0-03)
- `deploy-log.md` opened with its template

**Exit:** a commit on `main` passes every gate in CI, including the image smoke test.

Moved to the **Staging** phase (decision A14; first A13 put it at the end of phase 2): Terraform for
staging, the first staging deploy, the restore rehearsal, error tracking and log retention.

## Phase 1 — Foundation

**Goal:** the shared core every door stands on.

- **Identity:** accounts, passwordless login codes, tokens, public profile (roles, languages,
  locations, skills, links, credits, photo)
- **Tenancy:** companies, memberships and roles, invitations, company switcher, branding
  ("Powered by Prodmee"), company settings, fail-closed scoping with its test suite
- **Platform:** files (presigned upload and download, collections, visibility), notifications (in-app,
  polling), activity log, feature flags, usage and cost per model and per company, usage caps
- **Sícala core:** conversations stored, streaming replies, tool registry, confirmation flow, per-door
  prompts, model per company, attachments; first tools are profile and navigation only
- **App shell:** door switcher (only doors the user has), layout, design system ported from the
  current build, EN and ES
- **Admin:** platform admin (companies, users), company admin (members, invitations, roles, API key,
  model, usage)

**Chunks** (Pedram, 2026-11-12):

| Chunk | Scope |
|---|---|
| P1-01 | Accounts and login by email code |
| P1-02 | Companies, roles, invitations, company switcher, tenancy |
| P1-03 | App shell and design system |
| P1-04 | Profiles and files |
| P1-05 | Notifications, activity log, feature flags, Horizon |
| P1-06 | Sícala core with usage, cost and caps |
| P1-07 | Admin screens (including the platform-admin second factor) |

**Exit (proven locally and in CI):** two companies cannot see each other's data (proven by tests and
break-reverts); a user in two companies switches between them; Sícala streams a reply and runs a
confirmed tool.

## Phase 2 — Slate

**Goal:** the producer door at full depth. Everything the current production build does, plus the
project-depth features from the later prototypes.

- **Core (parity with production):** projects, 8-stage board with drag and drop, filters (including
  people), one-pager, edit, access (members, externals), co-productions between companies, checklist,
  comments, links, documents by collection, cover, auto-fill from documents, sales pipeline and buyers,
  single-project share links, showcases
- **Depth:** budget plan (categories, line items, currency, spent vs budget), talent shortlist,
  pre-production lists and document buckets, production documents with a current version, distribution
  list and "notify cast and crew" email, post and delivery buckets, decks, media
- **Sícala tools** for all of the above

**Chunks** (Pedram, 2026-11-15):

| Chunk | Scope |
|---|---|
| P2-01 | Projects, the stage board, checklist, comments, links (and a company's own formats and genres, C7) |
| P2-02 | Project access and co-productions |
| P2-03 | Documents, cover, auto-fill, Sícala attachments |
| P2-04 | Buyers, pitches, share links, showcases |
| P2-05 | Depth: budget plan, talent shortlist, pre-production, production documents, distribution list and notify, post and delivery |
| P2-06 | Sícala's Slate tools. Whole-document reading for long files: (1) a server-side PDF text reader; a PDF with a text layer is read whole, as text, beyond the page limit; (2) a scanned PDF (little or no text layer) is transcribed by AI in batches, marked as such, with the cost shown first; (3) decks and visual PDFs keep the page-with-pictures route; (4) a higher text cap sized to a long feature script or bible, with the cost shown before a large read. Search inside documents is optional, not the main route. Test with real client scripts for reading order. Pedram's ruling of 2026-11-18. Also the cost note for large documents (TD-061) |

**Exit (proven locally and in CI):** every feature in the production build works; the depth features
match vJul23. No staging in phase 2 (decision A14).

## Staging (its own phase; decision A14)

**Started when Pedram says, and before phase 5 at the latest.**

**Goal:** a staging environment that serves the current build, with its operations proven once.

- Terraform for staging (VPC, RDS, ElastiCache, S3, CloudFront, ECS `api`, `worker` and `scheduler`
  from the P0-03 image, SES, Secrets Manager); the first deploy
- One database restore rehearsed and recorded; error tracking and log retention chosen (`services.md`)
- The twelve tech-debt rows waiting for it: TD-004, 007, 009, 010, 013, 016, 019, 023, 027, 037,
  045, 046 (`tech-debt.md`)

**Exit:** staging serves the build of the phase before it, and a restore has been done once and logged.

**As built (2026-11-28; S-01, S-02, S-03, CH-006):** the spec above is kept as it was written; what
differs:
- **No SES** (R4): staging has no outbound mail; sign-in uses the fixed code (CH-005, TD-079).
  Everything else in the first bullet is built, the first deploy included (`deploy-log.md`).
- **Sixteen rows reviewed, not twelve** (the kickoff added TD-028, 060, 063, 064; ruling Q7): ten for
  this phase, six wait (TD-019, 023, 028, 060, 063, 064). Of the ten, eight are closed (TD-004, 007,
  009, 016, 027, 037, 045, 046; the last four closed 2026-11-29 with their proofs). Two stay open with
  their missing step named: TD-010 (built and tested; the staging proof of the caller's address is not
  done, since the app logs no client address) and TD-013 (the header is built and proven on staging; the
  meta tag is not yet removed).
- Error tracking and log retention: CloudWatch only, 14 days (Q5, Q6).

**Deferred by Pedram's ruling R7 (2026-11-28):** staging is for testing, so the restore rehearsal,
proving the alarms and narrowing the deployer's permissions wait until before production (TD-084,
TD-085, TD-086). The phase's exit "a restore done once and logged" is deferred with them.

**Closed 2026-12-06 (Pedram's ruling S1).** Pedram walked staging (steps 1–47 of the merged list in
`CH-010-review.md`, covering W1–W10, CH-007, CH-008, CH-009 and CH-010); his fixes are CH-011. R7's
deferred items stay due before production: TD-084, TD-085, TD-086, and from the 2026-12-04 incident
TD-100, TD-101, TD-102. Phase 4 is next (S2).

## Phase 3 — Greenlight

**Goal:** the greenlight committee, as described in the prototype.

- Committee per company; approvers per stage
- Six stages: submission and intake, initial review, gut-check, four-quadrant analysis, ready for
  greenlight (22-document checklist), committee vote
- Voting rules (one yes at approver gates, majority at quadrant and committee), close vote early,
  needs development, reopen, reconsider, decision log, feed announcements
- **Sícala tools** for the greenlight flow

**How it runs (Pedram, 2026-11-24):** one run in two parts, A: the committee flow; B: Sícala's
greenlight tools; one walk, at the end of the run (PROCESS.md §3, short walks).

**Exit (proven locally and in CI; on staging too if the Staging phase has run, A14):** a project goes from submission to greenlit, every rule covered by tests.

## Phase 4 — Content marketplace

**Goal:** the writer door and the producer's marketplace, as one shared record.

- Writer persona and onboarding; publishing stories; documents public or gated
- Producer side: discover, search and filter stories, interest, access requests, grants
- Offers with six deal types, exclusivity, term, negotiation thread (offer, counter, revised, accept,
  decline, withdraw), frozen competing offers
- Accepted deal creates a project in the producer's company, linked to the story
- **Sícala:** writer-door assistant and producer marketplace tools

**Exit (proven locally and in CI; on staging too if the Staging phase has run, A14):** a writer and a producer complete a deal end to end, each from their own door.

**Closed 2026-12-08** (three runs, each walked on staging; the run 3 walk's fixes Z1–Z6 on `main` =
`dc991c5` and deployed, run 47977656173), pending only Pedram's short look (Z1, Z2, Z4;
`P4-walk-fixes-review.md`). The exit is proven by `content-deal.spec.ts` (local, CI) and on staging.

## Phase 5 — Social

**Goal:** the shared community layer across doors.

- Feed with posts, media, links, likes, comments, reposts, share menu; system posts
- Connections (request, accept, ignore, withdraw), follows, mini profile cards
- Direct messages with unread counts; offer threads linked to deals
- Realtime with Reverb for messages, notifications and live offer threads
- Email notifications per user preference (flags default off)

**Exit:** two users connect, message and see each other's posts in real time on staging.

## Phase 6 — Executive Producer

**Goal:** the script-breakdown and booking module, inside the Slate door (no iframe).

- Choose a project screenplay; server-side text extraction; chunked AI breakdowns as background jobs
  with progress: summary, budget overview, casting, crew, locations, equipment, product placement
- Characters, AI character images (behind a flag; OpenAI image key per company)
- Booking pipelines per department (slots, candidates, contacted to booked)
- Cast table and crew table with custom columns, requirements, offers, legal documents, signed contracts
- Job postings, applicants (board, grid, list, detail; ratings, notes, files; paged for 15,000 rows)
- Per-user tab permissions and Sícala chat scope; CSV and PDF export; PT and FR languages
- **Sícala tools** for EP

**Exit:** a script goes from upload to full breakdown and booked roles on staging.

## Phase 7 — Crew

**Goal:** the crew door, sharing postings and applications with EP.

- Crew persona and onboarding; departments, rates, availability calendar, reels, verification badges
- Crew directory for producers (search, filters, invite)
- Open postings for crew; apply; application status; invitations
- **Sícala:** crew-door assistant

**Exit:** a producer posts a role, a crew member applies from the crew door, the producer books them.

## Phase 8 — Hardening, import and cutover

**Goal:** production-ready, old data in, users moved.

- Security review (tenancy, policies, file access, AI tool permissions), dependency audit
- Load test against the scale targets; query review
- Personal-data map complete; account export and erasure working
- Production environment provisioned (Terraform), SES out of sandbox, backups and restore rehearsed
- **Import rehearsals** against copies of the old database, at least two, counts reconciled
- **Cutover:** freeze the old platform, final import, DNS switch, verification, users notified
- Old platform kept read-only for the rollback window, then retired

**Exit:** users work on the new platform with their old data; the old platform is read-only.

---

## What is not planned yet

Billing and subscriptions, mobile apps, public marketing site, payments between producers and writers.
Each will get its own phase when needed.
