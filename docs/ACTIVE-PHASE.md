# Active phase

**Staging** (see `PHASES.md`, decision A14): **started 2026-11-27** (Pedram's kickoff). Claude Code is
the operator for staging only (R2); nothing changes in AWS without Pedram's "go" on a saved plan (R3).
Inventory and plan: `docs/reviews/STAGING-plan.md`, ruled (Q1–Q11, R5, R6). **S-01 Foundations** built on
`chunk/staging-01` (review `S-01-review.md`), its Terraform plans saved, waiting for Pedram's "go".
CH-005 (the staging fixed sign-in code, R4) landed 2026-11-27: CI green at `12398d2`
(https://github.com/pedram-kh/prodmee-platform/actions/runs/46059027004), `main` = `0bab8b6`. Nothing
created in AWS.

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

Changed: 2026-11-27 (S-01 built; CH-005 landed) · 2026-11-27 (phase 3 closed, R1; Staging started) · 2026-11-27 (P3 landed) · 2026-11-27 (phase 3 started; CH-002, CH-003, CH-004 landed) · 2026-11-25 (CH-001 landed) · 2026-11-24 (phase 2 closed) · 2026-11-15 · Previous: Phase 1 — Foundation, closed 2026-11-15
(P1-01, P1-02, P1-03, P1-04, P1-05, P1-06, P1-07)
