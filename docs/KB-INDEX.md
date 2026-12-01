# Knowledge-base index

What is uploaded to the Claude Project, and where each file lives in the repository.

- The repository is the only working copy. Only Claude Code writes and commits docs.
- Claude is read-only: it reads the docs and code straight from the repository, read-only (GitHub, or
  Pedram's local clone), during reviews, so nothing is synced after each chunk.
- The Project holds a snapshot for chats without repository access. At each phase boundary Claude tells
  Pedram the snapshot is due; when Pedram says go, Claude uploads the changed files to the same paths
  (this replaces them) and deletes the Project copy of any file renamed, moved or removed. This is
  Claude's only write, and only to the Project, never to the repository.
- If the Project and the repository disagree, the repository wins.

| Project path | Repository path | Kind |
|---|---|---|
| repo-root/CLAUDE.md | CLAUDE.md | Instructions for Claude Code |
| docs/00-MASTER-ARCHITECTURE.md | docs/00-MASTER-ARCHITECTURE.md | Foundation |
| docs/02-CONVENTIONS.md | docs/02-CONVENTIONS.md | Foundation |
| docs/03-DATA-MODEL.md | docs/03-DATA-MODEL.md | Foundation |
| docs/04-API-DESIGN.md | docs/04-API-DESIGN.md | Foundation |
| docs/05-SECURITY.md | docs/05-SECURITY.md | Foundation |
| docs/DESIGN-SYSTEM.md | docs/DESIGN-SYSTEM.md | Foundation |
| docs/07-TESTING.md | docs/07-TESTING.md | Foundation |
| docs/PHASES.md | docs/PHASES.md | Phases |
| docs/ACTIVE-PHASE.md | docs/ACTIVE-PHASE.md | Phases |
| docs/PROCESS.md | docs/PROCESS.md | Process |
| docs/STANDARDS.md | docs/STANDARDS.md | Process |
| docs/MIGRATION-PLAN.md | docs/MIGRATION-PLAN.md | Migration |
| docs/security/tenancy.md | docs/security/tenancy.md | Security |
| docs/security/pii-map.md | docs/security/pii-map.md | Security |
| docs/feature-flags.md | docs/feature-flags.md | Registry |
| docs/services.md | docs/services.md | Registry |
| docs/tech-debt.md | docs/tech-debt.md | Registry |
| docs/runbooks/deploy-log.md | docs/runbooks/deploy-log.md | Production record |
| docs/reviews/change-log.md | docs/reviews/change-log.md | State |
| docs/reviews/RESUMPTION-TEMPLATE.md | docs/reviews/RESUMPTION-TEMPLATE.md | State |
| docs/KB-INDEX.md | docs/KB-INDEX.md | This file |

Kept in the repository only (not uploaded): `docs/tech-debt-closed.md`, `docs/reviews/resumption-history.md`,
`docs/reviews/change-log-history.md` (the phase 0 and phase 1 change-log entries),
per-chunk files (`<chunk>-inventory | plan | review | break-reverts | walk.md`) once their chunk is closed.
Open chunks' plan and review files are uploaded while under review, then removed.
The prototypes in `docs/reference/` are kept in the repository only: `prodmee-slate-content-crew-ep_vJul23l.html`
(the reference for phases 1–3) and, since 2026-12-01, `prodmee-6doors_vJul23hh.html` ("One platform · six doors"),
from which **only Tasks and Calendar** are taken so far (CH-010); its other doors need their own rulings.
