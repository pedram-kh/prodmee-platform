# Active phase

**None active.** Phase 4 **closed on 2026-12-08** (Pedram's short look at Z1, Z2, Z4 done, fine;
`docs/reviews/P4-walk-fixes-review.md`). Phase 5 (Social) is **not started** until Pedram says.
Changes meanwhile are CH-nnn. **Staging is behind `main` on purpose** (Pedram, 2026-12-10: "no staging
deploy"): staging runs `5081397` (run 48106207733, revision 17); `main` holds LEGACY-01, Carbon 3.15.2 and
LEGACY-02 (deploy-log, "staging — 2026-12-10 — NOT DEPLOYED").

Latest: **PROD-COMPOSE-01** (2026-12-10, rulings C1–C8): production on Docker Compose on one server operated
by the colleague, from two public images (`publish-images`: API and web), PostgreSQL 16, Valkey, his Traefik,
files in S3 through a limited key, secrets in one env file, nightly encrypted dumps; runbook
`docs/runbooks/deploy-compose.md`. The AWS path (`infra/terraform/production`, `deploy-cutover.md`) is kept,
not in use. Process exception (Pedram): no local gate board, CI is the gate. The repository is public on purpose;
its clean-up is postponed (TD-125). Review `docs/reviews/PROD-COMPOSE-01-review.md`.

Before it: **LEGACY-02** (run 2, 2026-12-10, rulings R1–R7): `legacy:files-copy`, the handover bucket, the clean
start, R3, R5 (37 coproduction, 80 proprietary on the fresh local rehearsal), honest large PDFs,
`infra/terraform/production` (validated, never applied) and `docs/runbooks/deploy-cutover.md` for the colleague.
Cleared by Claude (CTO review) subject to green CI; rulings of 2026-12-10: Postmark SMTP, TD-100 by hand,
B4 production deploys by hand (no workflow: GitHub cannot require a reviewer on this private repository), B5 a
basic WAF in production, the SHA-256 mismatch test. Lands on `main` through `scripts/fast-forward-main.sh` once
CI is green at its commit; **no staging deploy**. No AWS call was made. Review `docs/reviews/LEGACY-02-review.md`.

Before it: **LEGACY-01** (the old platform's import, pulled forward on 2026-12-09; run 1 of 3): `legacy:import`,
`legacy_id_map` and old showcase deep links (M5), Files takes Word, Excel and video (Q5), 500 MB documents (Q6);
rehearsed locally on `prodmee_rehearsal` (Failed 0). **On `main` = `c6b9643`** (2026-12-10, through the guard;
CI 48381519828); staging still runs `5081397`. Run 2 is production (Pedram's colleague builds it; the import and the
file copy before the domain switch), run 3 the cutover. Review `docs/reviews/LEGACY-01-review.md`.

Before it: **CH-012** (`content.enabled` hides the content marketplace; P1 = C): on `main` and deployed; on
staging `content.enabled` is **off** and `signup.open` **off** (H5, read back). Pedram's look owed
(`docs/reviews/CH-012-review.md`).

Before it: **Phase 4 — Content marketplace** (see `PHASES.md`; ruling S2): **started 2026-12-06** (Pedram's
kickoff). The writer door and the producer's marketplace, as one shared record. Branch
`chunk/p4-content` from `main` = `481dfa0`. Inventories: `docs/reviews/P4-inventory-prototype.md`
(I1) and `P4-inventory-repo.md` (I2, I3); plan `docs/reviews/P4-plan.md`: **cleared 2026-12-06**
(P1–P14 = A; P1 changed by Pedram: sign-up on on staging; conditions Q1–Q6). Three runs, one walk each
on staging: **run 1** (the writer's side and discovery: `P4-run1-review.md`; walked, closed), **run 2**
(access and deals, with run 1's walk fixes W1–W3: `P4-run2-review.md`; walked, closed), **run 3**
(Sícala in both doors, V1–V4: `P4-run3-review.md`; walked 2026-12-08), and the run 3 walk's fixes Z1–Z6
(`P4-walk-fixes-review.md`). **Closed 2026-12-08** (Pedram's short look done, fine). A run lands on `main` only after Pedram's walk of the run before it is
done and its fixes are in. References: both prototypes; the newer
(`prodmee-6doors_vJul23hh.html`) is followed where they differ.

Before it: **CH-011** (the staging walk's fixes, X1–X10): on `main` = `364d3cc` and deployed (run
47610545108, revision 12); `tasks:copy-assignees` on staging 2, 2, 0. R7's deferred items stay due
before production: TD-084, TD-085, TD-086, TD-100, TD-101, TD-102.

Before it: **Staging** (see `PHASES.md`, decision A14): **started 2026-11-27** (Pedram's kickoff), **closed 2026-12-06** (S1). Claude Code is
the operator for staging only (R2); nothing changes in AWS without Pedram's "go" on a shown plan (R3).
Plan: `docs/reviews/STAGING-plan.md`, ruled (Q1–Q12, R4–R8).

- **On `main` and deployed:** S-01 Foundations (Terraform, applied 2026-11-27), S-02 the first deploy
  and the seed, S-03 (TD-045, TD-046, enrolment with no expiry, the measurements), CH-006 (Sícala
  replies longer than 30 s, TD-037). `main` = `494c107` before this docs commit; staging runs `d55cd7a`
  (deploy run https://github.com/pedram-kh/prodmee-platform/actions/runs/46187975202). Record:
  `docs/runbooks/deploy-log.md`.
- **Address:** https://dzcir7kfa8py8.cloudfront.net (eu-west-1). Not protected (Q9 = C): no WAF, no
  secret link, only "do not index".
- **Sign-in:** no outbound mail (R4); the fixed sign-in code is on (CH-005, TD-079; the value is
  Pedram's, in the staging secret store only). Seed accounts: `docs/runbooks/staging.md`.
- **Platform admin:** one, created 2026-11-28 (R8c) with enrolment open with no expiry; nobody has
  signed in as it and no second factor is enrolled. Its email is in the S-03 report only, not in the repository.
- **Deferred by R7 until before production:** narrowing the deployer's permissions (TD-084), the
  database restore rehearsal (TD-085; the phase's exit "a restore done once and logged" waits with it),
  proving the alarms and confirming their email (TD-086).
- **CH-007** (F1–F9, TD-010 and TD-013 closed) with ruling B: on `main` = `4b97d59` and deployed
  (run 46477718884). **CH-008** (groups) and **CH-009** (greenlight pill, production type): on `main` =
  `e1c4451` and deployed (run 46501887365). Open: Pedram's look on staging (the walk in `CH-009-review.md`).
- **CH-010** (tasks, calendar, the subscribe link) and the security updates of 2026-12-05: on `main` and
  deployed (`deploy-log.md`).
- **Walked 2026-12-06** (all of the above, one merged list); the phase closed (S1).

CH-005 (the staging fixed sign-in code, R4) landed 2026-11-27: CI green at `12398d2`
(https://github.com/pedram-kh/prodmee-platform/actions/runs/46059027004), `main` = `0bab8b6`.

Before it: **Phase 3 — Greenlight**: **closed 2026-11-27** (R1). Started 2026-11-27. One run in two parts (A: the
committee flow; B: Sícala's greenlight tools) and one walk at the end (Pedram, 2026-11-24). Branch
`chunk/p3-greenlight` from `main` = `origin/main` = `41afcdb`. Inventory and plan:
`docs/reviews/P3-plan.md`, **cleared 2026-11-27** (rulings P1–P12, conditions C1–C6). Parts A and B built (review `P3-review.md`), walked, fixed (`4651ac2`); Pedram's look done, all ok.
Pedram's "go" on 2026-11-27: CI green at `53df3f4` (https://github.com/pedram-kh/prodmee-platform/actions/runs/45974219571), `main` fast-forwarded to
"P3: CI green and close" after CI is green at it.

Before it: **Phase 2 — Slate** (see `PHASES.md`): **closed 2026-11-24.** All six chunks landed; P2-06, the last,
is green in CI at `fd2664a` (https://github.com/pedram-kh/prodmee-platform/actions/runs/45363735354);
`main` = `origin/main` = `39f085e` ("P2-06: CI green and close"), green in CI
(https://github.com/pedram-kh/prodmee-platform/actions/runs/45365912655) and fast-forwarded on
2026-11-24 (TD-008). The next phase (Staging or phase 3) is not started until Pedram says; changes
meanwhile are CH-nnn. CH-001 (the design system) landed 2026-11-25: Pedram's "go", CI green at
`788f301` (https://github.com/pedram-kh/prodmee-platform/actions/runs/45708323457), `main` fast-forwarded to
"CH-001: CI green and close" after CI is green at it. CH-002 (sign out on a 401 only, TD-074) and
CH-003 (the client showcase as a carousel) landed 2026-11-27 with CH-004 (Symfony 8.1.12, security):
Pedram's "go", CI green at `657f2a4` (https://github.com/pedram-kh/prodmee-platform/actions/runs/45906987772), `main` fast-forwarded to
"CI green and close" after CI is green at it.

Changed: 2026-12-06 (phase 4 started: inventory and plan) · 2026-12-06 (Staging closed, S1; CH-011; phase 4 next, S2) · 2026-11-29 (docs catch-up: S-01 to S-03 and CH-006 on `main` and deployed; the walk open) · 2026-11-27 (S-01 built; CH-005 landed) · 2026-11-27 (phase 3 closed, R1; Staging started) · 2026-11-27 (P3 landed) · 2026-11-27 (phase 3 started; CH-002, CH-003, CH-004 landed) · 2026-11-25 (CH-001 landed) · 2026-11-24 (phase 2 closed) · 2026-11-15 · Previous: Phase 1 — Foundation, closed 2026-11-15
(P1-01, P1-02, P1-03, P1-04, P1-05, P1-06, P1-07)
