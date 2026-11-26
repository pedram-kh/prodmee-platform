# CH-004 — Symfony 8.1.12 (security) — review

Status: built on `chunk/ch-002-003-signout-showcase`, commit `3712dc8`; lands with CH-002 and CH-003.
Rulings: Claude's "RULING: A, recorded as its own change CH-004 on this branch", then "RULING: A.
CH-004 updates exactly these six" (2026-11-26).

PROD-DATA RISK: NONE. One file changes, `api/composer.lock`. No migration, no code change.

## Why

CI at the pushed close commit `31a36a4` failed in the `api` job's step "Audit production PHP packages
(fails on any advisory)" ([run 45824809913](https://github.com/pedram-kh/prodmee-platform/actions/runs/45824809913)).
The other four jobs passed. The audit found five advisories, all published on 2026-11-25:

| Advisory | Package | Title |
|---|---|---|
| CVE-2026-133743 | symfony/http-kernel | Inline fragments let untrusted forwarded headers change the URLs of asset() and absolute_url() |
| CVE-2026-133751 | symfony/mailer | require_tls can be bypassed by a man in the middle |
| CVE-2026-133755 | symfony/mailer | Mailer trusts replies that a man in the middle injects right after STARTTLS |
| CVE-2026-133746 | symfony/routing | UrlGenerator can still generate URLs to another host |
| CVE-2026-133754 | symfony/routing | UrlGenerator lets host placeholder values send generated URLs to another host |

The local board at `cf85978` (03:51 UTC) had found no advisories. The advisory database changed after
that, and `main` has the same lock file.

## What moved

First attempt, as ruled: `composer update symfony/http-kernel symfony/mailer symfony/routing
--with-dependencies`. It moved eight packages. Two were outside the Symfony 8.1 patch line:
`egulias/email-validator` 4.0.4 → 4.0.5 and `symfony/polyfill-php85` 1.43.0 → 1.44.0. I stopped,
reverted the lock file and reported. Updating only the three named packages does not resolve, because
their 8.1.12 versions need http-foundation 8.1.12.

As built, per the second ruling: `composer update` of exactly six packages, without
`--with-dependencies`. Composer's output: `Lock file operations: 0 installs, 6 updates, 0 removals`.

| Package | Old | New |
|---|---|---|
| symfony/http-foundation | 8.1.11 | 8.1.12 |
| symfony/http-kernel | 8.1.11 | 8.1.12 |
| symfony/mailer | 8.1.10 | 8.1.12 |
| symfony/mime | 8.1.10 | 8.1.12 |
| symfony/routing | 8.1.11 | 8.1.12 |
| symfony/var-dumper | 8.1.10 | 8.1.12 |

The lock file diff is `api/composer.lock | 88 ++++----, 44 insertions(+), 44 deletions(-)`. It has
twelve `"version"` lines (six old, six new) and the matching `reference`, `url`, `source` and time
lines. Besides those, it changes two constraints inside http-kernel's own entry:
`"symfony/http-foundation": "^7.4|^8.0"` → `"^7.4.24|^8.1.12"` (require) and
`"symfony/dependency-injection": "<8.1"` → `"<8.1.12"` (conflict).
symfony/dependency-injection is not installed. `egulias/email-validator` stays 4.0.4 and
`symfony/polyfill-php85` stays 1.43.0 (`composer show --locked`).

## Release notes (Symfony v8.1.12, the six components)

Source: the v8.1.12 release on GitHub (symfony/symfony), the entries tagged with the six components.
mailer, mime and var-dumper also skip 8.1.11; that release has no entries for them.

- **Sign-in code mail (Mailer, Mime).** The two mailer security fixes harden STARTTLS and
  `require_tls` against a man in the middle. Our smtp transport sets neither `require_tls` nor a
  scheme (`config/mail.php`, `MAIL_SCHEME=null`). Locally it sends to Mailpit, and tests use the
  `array` mailer. Mail sent to an honest server behaves the same. "Require TLS when bridges connect
  with STARTTLS" and the Sweego, AhaSend and Postal fixes are for bridges we don't install. The Mime
  fixes ("preserve zero-valued names", "zero-valued stream bodies", the S/MIME CRLF split) only keep
  content that was being dropped. **No change we rely on.**
- **Route matching (Routing).** The security fixes concern generated URLs pointing to another host,
  host placeholders, and router redirects to `//`. We have no host routes (no `->domain()` in
  `routes/` or `app/`), and our only requirements are `whereUuid` and `whereIn`, so the fixes for host
  variables and named groups in compiled matchers don't apply to us. The image runs
  `artisan optimize`, so production uses the compiled matcher. "Compiled matchers accepting extra
  trailing slashes on static routes" is a fix there, and Laravel strips the trailing slash before
  matching. The image smoke test passes on the compiled routes (`/api/v1/live`, `/health`, `/me`
  401). **No change we rely on.**
- **Error responses (HttpKernel, HttpFoundation).** No entry changes how errors are rendered. The
  HttpCache, `#[MapQueryParameter]`, `#[MapRequestPayload]` and `#[RateLimit]` fixes concern Symfony
  features Laravel doesn't use. CVE-2026-133743 makes 127.0.0.1 trusted only for SubRequestHandler's
  requests. We configure no trusted proxies, so `$request->ip()` (the rate-limit keys) is still the
  connection's address. The IpUtils changes (IPv4-mapped addresses, cache size) would only matter
  for trusted-proxy matching, which we don't use. The `/me` 401 JSON and the health 503 JSON are
  unchanged in the smoke test, and the 1122 API tests pass. **No change we rely on.**
- **VarDumper.** Escaping in the HTML dumper only, a development tool.

## Gates (ruling step 3)

**First run, failed because the services were down** (`CH-004-gates-run1-services-down.txt`). The
Prodmee containers had exited cleanly 13 hours earlier (`docker compose ps`: `Exited (0) 13 hours
ago`). `composer test` failed: 1071 failed, 51 passed, all `SQLSTATE[08006] … port 5440 failed:
Connection refused`. The contract check and the image smoke test failed for the same reason. The
audit, analyse, format:check and the image build passed. I started the services again with
`docker compose up -d --wait`, which reuses the existing volumes and writes no data.

**Second run, at `31a36a4` with the updated lock file, the same content as `3712dc8`**
(`CH-004-gates.txt`, whole output):

| Gate | Result |
|---|---|
| `composer audit --no-dev --abandoned=report` | exit 0: `No security vulnerability advisories found.` |
| `composer test` | exit 0: `Tests: 1122 passed (7965 assertions)` |
| `composer analyse` | exit 0: `[OK] No errors` |
| `composer format:check` | exit 0: pint passed |
| `scripts/check-contract.sh` | exit 0: spec and client regenerated and unchanged |
| `docker build -t prodmee-api:local api/` | exit 0 |
| `scripts/smoke-image.sh prodmee-api:local` | exit 0: `Image smoke test passed.` |

## Deviation (ruled, step 5)

The full local gate board is not re-run. The web is unchanged since the board at `cf85978`, the API
gates above were re-run, and CI's e2e job at the pushed commit is the end-to-end evidence. `main`
moves only after CI is green at that exact commit.

## Tech debt

None new.

## CI

CI at the first pushed close `31a36a4`: red in the `api` job's audit only ([run 45824809913](https://github.com/pedram-kh/prodmee-platform/actions/runs/45824809913)); CH-004 followed.
CI green at `657f2a4`, all five jobs: https://github.com/pedram-kh/prodmee-platform/actions/runs/45906987772 (e2e 24m10s, image 4m40s, web 3m54s, api 3m29s, contract 1m13s). `main` is fast-forwarded to "CI green and close"
after CI is green at it.

_Provenance: drafted by Claude Code_
