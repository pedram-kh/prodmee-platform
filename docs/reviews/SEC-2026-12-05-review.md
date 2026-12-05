# Security updates 2026-12-05: laravel/framework and vue-i18n — review

Why: on 2026-12-04 CI at `a2aff0e` failed on 14 new advisories against `laravel/framework` 13.42.0
(1 high, 12 medium, 1 low; published 2026-12-03/04; fixed in 13.44.1); the board for the update then
found new advisories in `vue-i18n` 11.4.18 (GHSA-9qc3-h48f-7h96 high, fixed in 11.4.19;
GHSA-786j-gfwp-vhm5 moderate, fixed in 11.4.22). Pedram's rulings R1–R4 (2026-12-05).
PROD-DATA RISK: none (dependencies, one private method rename, CI scripts; no data, no migration).

## Laravel, the smallest change (R2): commit `e800bd6`

From the lock at `a2aff0e`, `composer update laravel/framework` alone (no `--with-dependencies`):

| Package | From | To | prod/dev | Inside composer.json's range |
|---|---|---|---|---|
| laravel/framework | v13.42.0 | v13.45.0 | prod | `^13.17`: yes |

One package moved, nothing else. `composer.json` unchanged. `composer audit --no-dev`: **no
advisories** (no widening needed). Laravel 13.45's `FormRequest` has its own `models()`, so
`UpdateCompanyRequest`'s private static helper of that name is now `sicalaModels()` (a rename; same
rules). The image rebuild at deploy takes Debian's OpenSSL 3.5.10 (the image scan's 5 HIGH; TD-082).

### What happened first, and why it was undone

The first update (`6c4af83`, never pushed; kept on the branch `sec-2026-12-05-wide-backup`) used
`--with-dependencies` and moved 37 packages: 35 updates, `symfony/polyfill-deepclone` installed,
`symfony/polyfill-uuid` removed:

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


None of the 36 others was required: a dry run of `composer update laravel/framework` without
`--with-dependencies`, from the same old lock, resolved with one update. Claude's review point 1
asked; Pedram's ruling R2 had it redone as the smallest change, since the full board had to run again
anyway. Standing rule since: STANDARDS §5.7.

## vue-i18n, the smallest change (R1): commit `ec1f304`

`npm install vue-i18n@11.4.22` (the smallest version clearing both advisories), then `package.json`
restored to `^11.4.18` and the lock re-synced (`npm install --package-lock-only`): only
`package-lock.json` changed. Every package that moved:

| Package | From | To | Why it moved |
|---|---|---|---|
| vue-i18n | 11.4.18 | 11.4.22 | the advisories |
| @intlify/core-base | 11.4.18 | 11.4.22 | vue-i18n 11.4.22 pins it exactly (and it carries the advisories) |
| @intlify/shared | 11.4.18 | 11.4.22 | pinned exactly (carries the advisories) |
| @intlify/message-compiler | 11.4.18 | 11.4.22 | pinned exactly |
| @intlify/devtools-types | 11.4.18 | 11.4.22 | pinned exactly |

`npm run audit:check`: **passed, 0 advisories**. The app did not reach the flaws (no vue-i18n HTML
translation, no `escapeParameter`; its only `v-html` is Sícala's reply via `formatReply.ts`).

## The audits retry only on a failed download (R3): commit `2480f7d`

- `scripts/retry-audit.sh <command>` wraps CI's two blocking audits. It retries, up to three times
  with a 30 s pause, only a **download** failure: `composer audit` exit 100 with a network message or
  an HTTP 5xx ("could not be downloaded (HTTP/… 5xx)", curl errors, unresolved host, time-outs), or
  exit 75 from `web/scripts/audit-check.ts`, which now names npm's network errors and E5xx as
  "DOWNLOAD FAILED" instead of "could not be read". Exit 1 (a finding), a 4xx, or anything else
  returns at once: **a finding never retries and never passes**.
- Tests: `scripts/retry-audit.test.sh` (a CI step in the `api` job): a 502 twice then success passes
  after 3 runs; npm's exit 75 the same; a failure every time fails after 4 runs; a finding, exit 100
  without a network message, and a 404 each run once and fail. `audit-check.spec.ts`:
  `downloadFailed` is true for network codes and E5xx, false for 4xx, findings, unreadable reports.
- Break-reverts (all caught, verbatim in `SEC-2026-12-05-break-reverts.md`): SEC BR1 every failure
  retried (a finding too); SEC BR2 a download failure never retried; SEC BR3 npm's 4xx counted as a
  download failure.

## The guard on main (R4, accepted): `scripts/fast-forward-main.sh`

STANDARDS §4.9, CLAUDE.md §7: the **newest** CI run at the exact commit must be completed with
`success`, and the commit must fast-forward `origin/main`; then it pushes. Proved: refused `a2aff0e`
(run 47409234063, failure), `97d8f4e` (run 46633335856, failure), a commit with no run, a short SHA.

**R4 evidence, `97d8f4e`:** the same commit's "Audit production PHP packages" step succeeded at
10:37 UTC on 2026-12-01 (branch run 46628503540) and failed at 11:07 UTC (main's run 46633335856:
Packagist answered HTTP 502 to the advisory download). Re-running it today would fail on the
2026-12-03 Laravel advisories (a real finding), so it would prove nothing about the 502; not re-run.
`main` is not moved backwards.

## Gate board, CI, main, deploy

- An earlier board at `6c4af83` (the wide update): 18 of 19, the web audit failed (vue-i18n); kept as
  `SEC-2026-12-05-gate-board-6c4af83-web-audit-failed.txt`.
- Final board at `1ce5089`: **19 of 19** (`SEC-2026-12-05-gate-board.txt`): `composer audit` no
  advisories; `npm run audit:check` 0 advisories; API 1511 passed; web 486; e2e 71 and 71; contract;
  image smoke; actionlint.
- CI at `64084ab` (run 47564345441): **failed the image scan** (6 HIGH, Debian's OpenSSL 3.5.9):
  the CI build reused a cached `apt-get upgrade` layer (`#22 CACHED`, `cache-from: type=gha`), so the
  upgrade never ran; a fresh build's candidate was 3.5.10. Stopped; Pedram's ruling: refresh daily.
  `722f6fb`: `ARG APT_REFRESH` before the upgrade, CI passes the date. Locally the image has
  OpenSSL 3.5.10; Trivy v0.76.2 (fixable HIGH/CRITICAL): 0 in Debian, 0 in the PHP packages.
- Final board at `722f6fb`: **19 of 19** (`SEC-2026-12-05-gate-board.txt`; the one at `1ce5089` was
  also 19 of 19): both audits clean; API 1511; web 486; e2e 71 and 71; image smoke; actionlint.
- CI at `10a57ff` (run [47572344844](https://github.com/pedram-kh/prodmee-platform/actions/runs/47572344844)): **green**, all six jobs, the image scan included.
- `main` moved through the guard: `CI run 47572344844 at 10a57ff4ec8d3fab8b2edde87c3d488b8feb0a24:
  success. Fast-forwarding main.` → `a2aff0e..10a57ff`; `0 0`.
- Deployed to staging: run [47574763292](https://github.com/pedram-kh/prodmee-platform/actions/runs/47574763292),
  nothing to migrate, revision 11, the deploy's image scan 0 in Debian, **12 of 12 smoke checks**.
