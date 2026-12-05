# Security update 2026-12-05: laravel/framework 13.42.0 → 13.45.0 — review

Why: 14 advisories against `laravel/framework` (1 high, 12 medium, 1 low; published 2026-12-03/04;
all fixed in 13.44.1) failed CI's `composer audit` at `a2aff0e`. Pedram's go: 2026-12-05.
Commit `6c4af83`. PROD-DATA RISK: none.

## What changed

- `api/composer.lock` only; **`composer.json` is unchanged** (`git diff 6c4af83~1 6c4af83 --
  api/composer.json` is empty).
- One code change: Laravel 13.45 gives `FormRequest` its own `models()`; `UpdateCompanyRequest`'s
  private static helper of that name is now `sicalaModels()` (a rename; same rules).
- The image rebuild takes Debian's OpenSSL 3.5.10 (the image scan's 5 HIGH; TD-082).

## Every package that moved (Claude's review point 1)

| Package | From | To | prod/dev | Forced by laravel/framework 13.45.0? | Inside composer.json's range |
|---|---|---|---|---|---|
| egulias/email-validator | 4.0.4 | 4.0.5 | prod | no | (not in composer.json; its dependents' ranges) |
| guzzlehttp/guzzle | 8.3.1 | 8.6.2 | prod | no | (not in composer.json; its dependents' ranges) |
| guzzlehttp/promises | 3.1.0 | 3.2.0 | prod | no | (not in composer.json; its dependents' ranges) |
| guzzlehttp/psr7 | 3.2.0 | 3.6.0 | prod | no | (not in composer.json; its dependents' ranges) |
| laravel/framework | v13.42.0 | v13.45.0 | prod | yes (the advisory) | `^13.17`: yes |
| laravel/prompts | v0.3.27 | v0.3.28 | prod | no | (not in composer.json; its dependents' ranges) |
| league/commonmark | 2.10.7 | 2.10.11 | prod | no | (not in composer.json; its dependents' ranges) |
| league/uri | 7.10.0 | 7.10.1 | prod | no | (not in composer.json; its dependents' ranges) |
| league/uri-interfaces | 7.10.0 | 7.10.1 | prod | no | (not in composer.json; its dependents' ranges) |
| monolog/monolog | 3.12.1 | 3.13.0 | prod | no | (not in composer.json; its dependents' ranges) |
| nesbot/carbon | 3.15.1 | 3.15.2 | prod | no | (not in composer.json; its dependents' ranges) |
| ramsey/uuid | 4.9.4 | 4.10.0 | prod | no | (not in composer.json; its dependents' ranges) |
| symfony/clock | v8.1.9 | v8.2.0 | prod | no | (not in composer.json; its dependents' ranges) |
| symfony/console | v8.1.11 | v8.2.0 | prod | no | (not in composer.json; its dependents' ranges) |
| symfony/css-selector | v8.1.10 | v8.2.0 | prod | no | (not in composer.json; its dependents' ranges) |
| symfony/error-handler | v8.1.10 | v8.2.0 | prod | no | (not in composer.json; its dependents' ranges) |
| symfony/event-dispatcher | v8.1.5 | v8.2.0 | prod | no | (not in composer.json; its dependents' ranges) |
| symfony/finder | v8.1.11 | v8.2.0 | prod | no | (not in composer.json; its dependents' ranges) |
| symfony/http-foundation | v8.1.12 | v8.2.0 | prod | no | (not in composer.json; its dependents' ranges) |
| symfony/http-kernel | v8.1.12 | v8.2.0 | prod | no | (not in composer.json; its dependents' ranges) |
| symfony/mailer | v8.1.12 | v8.2.0 | prod | no | (not in composer.json; its dependents' ranges) |
| symfony/mime | v8.1.12 | v8.2.0 | prod | no | (not in composer.json; its dependents' ranges) |
| symfony/polyfill-deepclone | — | v1.44.1 | prod | no | (not in composer.json; its dependents' ranges) |
| symfony/polyfill-intl-grapheme | v1.43.3 | v1.44.1 | prod | no | (not in composer.json; its dependents' ranges) |
| symfony/polyfill-mbstring | v1.43.3 | v1.44.1 | prod | no | (not in composer.json; its dependents' ranges) |
| symfony/polyfill-php83 | v1.43.0 | v1.44.1 | prod | no | (not in composer.json; its dependents' ranges) |
| symfony/polyfill-php85 | v1.43.0 | v1.44.0 | prod | no | (not in composer.json; its dependents' ranges) |
| symfony/polyfill-php86 | v1.43.0 | v1.44.1 | prod | no | (not in composer.json; its dependents' ranges) |
| symfony/polyfill-uuid | v1.43.0 | removed | prod | no | (not in composer.json; its dependents' ranges) |
| symfony/process | v8.1.10 | v8.2.0 | prod | no | (not in composer.json; its dependents' ranges) |
| symfony/routing | v8.1.12 | v8.2.0 | prod | no | (not in composer.json; its dependents' ranges) |
| symfony/string | v8.1.10 | v8.2.0 | prod | no | (not in composer.json; its dependents' ranges) |
| symfony/translation | v8.1.11 | v8.2.0 | prod | no | (not in composer.json; its dependents' ranges) |
| symfony/uid | v8.1.9 | v8.2.0 | prod | no | (not in composer.json; its dependents' ranges) |
| symfony/var-dumper | v8.1.12 | v8.2.0 | prod | no | (not in composer.json; its dependents' ranges) |
| vlucas/phpdotenv | v5.8.0 | v5.8.1 | prod | no | (not in composer.json; its dependents' ranges) |
| webmozart/assert | 2.5.0 | 2.5.1 | dev | no | (not in composer.json; its dependents' ranges) |

37 packages changed.

**Was any of the 36 others forced by laravel/framework 13.45.0? No.** A dry run of
`composer update laravel/framework` **without** `--with-dependencies`, from the old lock in a
throwaway copy, resolves with **1 update** (`laravel/framework` v13.42.0 → v13.45.0) and nothing else.
The other 36 moved because the command I ran was `--with-dependencies`, which updates every
dependency of the named package within its constraints; that was wider than needed. Every new
version is inside the ranges Composer enforces: `laravel/framework` inside `composer.json`'s
`^13.17`; the others, which `composer.json` does not name, inside the ranges of the packages that
require them (the resolver refuses otherwise).

Pedram's ruling (point 2): accepted this once; the lock at `6c4af83` stands if the full board and CI
are green; the update is not re-run. Standing rule from now on: STANDARDS §5.7 (the smallest set).

## Checks

- `composer audit --no-dev`: no advisories. API 1511 passed; Larastan, Pint clean; contract unchanged.
- Gate board at `6c4af83`: **18 of 19**: every gate green but the **web** audit
  (`npm run audit:check`): new advisories in `vue-i18n` 11.4.18 and `@intlify/*` (GHSA-9qc3-h48f-7h96
  high, GHSA-786j-gfwp-vhm5 moderate), fixed in 11.4.19 and 11.4.22. Kept as
  `SEC-2026-12-05-gate-board-6c4af83-web-audit-failed.txt`. Not covered by the Laravel go: asked.
  The app does not use vue-i18n's HTML translation or `escapeParameter` (its only `v-html` is
  Sícala's reply, formatted by `formatReply.ts`), so the flaw is not reached; the gate stands.

## The guard on main (Claude's review point 4)

`scripts/fast-forward-main.sh <full SHA>` (STANDARDS §4.9, CLAUDE.md §7): the newest CI run at the
exact commit must be completed with `success`, and the commit must fast-forward `origin/main`; then it
pushes. Proved: refused `a2aff0e` (run 47409234063, failure), `97d8f4e` (run 46633335856, failure:
Packagist HTTP 502, found by this check), a commit with no run, a short SHA. Deploy log: the slip.
