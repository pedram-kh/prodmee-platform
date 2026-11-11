# 02 — Conventions

Status: v1 · 2026-11-11 · Owner: Claude (CTO)

## Repository and git

- Branches: `main` is always releasable. Work happens on `chunk/<chunk-id>-<slug>` (for example
  `chunk/p1-04-company-switcher`). Merged by fast-forward or squash after clearance.
- Commit messages: `<chunk-id>: <imperative summary>`; the docs commit is `<chunk-id>: docs`.
- Every commit passes formatting and static analysis; every pushed commit passes the full gate board.

## Backend (api/)

```
app/Domain/<Domain>/
  Models/            Eloquent models (company-owned ones use BelongsToCompany)
  Actions/           One class per use case (CreateProject, CastGreenlightVote)
  Services/          Public interface other domains may call
  Policies/
  Http/Controllers/  Thin; one resource per controller
  Http/Requests/     Validation
  Http/Resources/    JSON output
  Sicala/Tools/      Sícala tools for this domain
  Events/ Listeners/ Jobs/ Notifications/
```

- Names: tables plural snake_case; models singular PascalCase; columns snake_case; booleans `is_`/`has_`
  only when the meaning is not obvious; timestamps end in `_at`, dates in `_on`; money `*_minor`.
- Enums: PHP backed enums in `app/Domain/<Domain>/Enums`, values in English, lowercase snake_case.
- Actions are the only place that change state; controllers and Sícala tools both call actions, so the
  UI and the assistant behave the same way.
- Events are dispatched after commit (`ShouldDispatchAfterCommit`).
- Config constants (stages, checklists, deal types) live in `config/prodmee/*.php` and are exposed by a
  meta endpoint.

## Frontend (web/)

```
src/
  doors/slate/  doors/content/  doors/crew/     one folder per door
    <feature>/  views, components, store, routes
  shared/       layout, design-system, profile, feed, messages, sicala, notifications
  api/          generated client (do not edit by hand)
  i18n/         en.json, es.json (pt, fr later)
```

- Components PascalCase, one per file; composables `useX`; stores per feature with Pinia.
- No direct `fetch`/`axios` outside `src/api/`.
- Every string through `t()`; keys namespaced by door and feature (`slate.board.empty`).
- Design tokens (colours, spacing, type) in one file, ported from the current build's `style.css`.
- Accessible by default: labels on inputs, focus states, keyboard support on boards and modals.

## Docs

- Kebab-case names except the fixed upper-case process files; no spaces.
- Every doc has a status line with version, date and owner.
- No doc over 100 KB (`STANDARDS.md` §5.6).
