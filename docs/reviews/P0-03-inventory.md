# P0-03 inventory — production image, smoke test in CI

Status: v1 · 2026-11-12 · Author: Claude Code · Chunk: P0-03

PROD-DATA RISK: NONE — read-only reading of the old platform, public registry and API reads, and a
throwaway image built from a scratch copy of `api/` (outside the repository, deleted afterwards).
No environment exists or was created.

HEAD at start: `d44ede5` (`P0-02: CI run recorded`) = `origin/main`. Work branch: `chunk/p0-03-image`.

Repository setting verified read-only (P0-02 P4, applied by Pedram on 2026-11-12):

```text
$ gh api repos/pedram-kh/prodmee-platform/actions/permissions
{"enabled":true,"allowed_actions":"all","sha_pinning_required":true}
```

## Method

- **Old platform:** read-only, no `.env` files opened. Paths are relative to
  `content.prodmee/prodmee-slate-api/`.
- **Prototype:** to answer I3 and I4 with measurements instead of guesses, I built a throwaway
  multi-stage FrankenPHP image from `git archive HEAD api` in the session scratchpad. I ran it against
  the local Compose stack, measured it, then deleted the images. Nothing from it is in the repository;
  the plan proposes the real design.

---

## I1 — The old platform's Dockerfile, entrypoint, nginx and supervisor

| File | What it does (path:line) | Reuse? |
|---|---|---|
| `Dockerfile` | Single stage `php:8.4-fpm-alpine` (`Dockerfile:2`), **tag not pinned by digest**. `docker-php-ext-install pdo pdo_pgsql intl mbstring bcmath zip opcache` (`:4-5`). Copies the `composer` binary **into the runtime image** (`:8`). Installs no-dev dependencies before copying source, for layer caching (`:13-14`). Copies the whole context (`:17`). `chown` of `storage` and `bootstrap/cache` to `www-data` (`:18-19`). nginx and supervisor config (`:22-25`). `EXPOSE 8080` (`:27`). `ENTRYPOINT entrypoint.sh` + `CMD supervisord` (`:28-29`) | **Reuse:** dependencies before source (layer caching); the port 8080 convention. **Don't reuse:** one stage with composer left in the image; unpinned base; no `USER` (the container starts as root) |
| `docker/entrypoint.sh` | `config:cache`, `route:cache`, `view:cache` each with `\|\| true` (`:5-7`). **Runs `migrate --force \|\| true` on every boot** unless `RUN_MIGRATIONS=false` (`:10-12`). Then `exec "$@"` (`:14`) | **Reuse:** the `exec "$@"` pattern. **Don't reuse:** migrations on boot (D4 forbids it; STANDARDS §2.6); `\|\| true` swallowing failures |
| `docker/nginx.conf` | `user www-data` (`:1`); logs to stdout/stderr (`:4,11`); `client_max_body_size 50M` (`:14`, unnecessary with presigned uploads); `try_files … /index.php` (`:23`); FastCGI to `127.0.0.1:9000` (`:27`); denies dotfiles (`:33`) | **Reuse:** logs to stdout/stderr; dotfile deny. The rest disappears if the HTTP server is FrankenPHP (I3) |
| `docker/supervisord.conf` | `nodaemon`; runs `php-fpm -F` and `nginx` as two programs with `autorestart` (`:6-20`) | **Don't reuse.** Two processes in one container, supervised inside it, hide crashes from the orchestrator (ECS restarts tasks itself) |
| `.dockerignore` | Excludes `.git`, `vendor`, `tests`, `.env`, `infra`, `*.md`, storage caches (`:1-13`) | **Reuse,** adapted (also exclude `openapi/` and `.env.*`) |
| `infra/ecs.tf` | Target group health check on Laravel's **`/up`**, 200, every 30 s (`:22-28`). One container, `image = …:latest` (`:147`), port 8080 (`:149`) | **Reuse:** a shallow liveness path (D5, P3). **Don't reuse:** `:latest` |

## I2 — PHP extensions and system packages

**Required by production dependencies today** (`composer check-platform-reqs --no-dev`, verbatim):

```text
ext-ctype            *          success provided by symfony/polyfill-ctype
ext-dom              20031129   success
ext-fileinfo         8.4.27     success
ext-filter           8.4.27     success
ext-hash             8.4.27     success
ext-iconv            8.4.27     success
ext-json             8.4.27     success
ext-libxml           8.4.27     success
ext-mbstring         *          success provided by symfony/polyfill-mbstring
ext-openssl          8.4.27     success
ext-pcre             8.4.27     success
ext-session          8.4.27     success
ext-simplexml        8.4.27     success
ext-tokenizer        8.4.27     success
php                  8.4.27     success
```

All of these ship with the official PHP images. Extensions the app chooses at runtime, which Composer
cannot see:

| Extension | Why | When |
|---|---|---|
| `pdo_pgsql` | Postgres, the only database | Now |
| `redis` (phpredis) | Cache, queue, health; P0-01 ruling P2 = A | Now |
| `opcache` | Production performance | Now |
| `intl` | Locale-aware formatting (EN/ES now, PT/FR later), Laravel `Number` helpers | Now (cheap; avoids a later rebuild surprise) |
| `pcntl`, `posix` | Laravel Horizon (worker); `queue:work` signal handling | Now for the shared image (P1), used from phase 1 |
| `bcmath` | Possibly money maths. Money is `*_minor` integers, so not needed | Not now |
| `gd` or `imagick` | Cover cropping and page images (architecture §11) | Phase 2, with that feature |
| `zip` | No current user | Not now |

**System packages later, not added now:** **Poppler** (`pdftotext`, `pdftoppm`) for the worker's PDF
text and page images (architecture §11), phase 2 or 6 depending on which feature arrives first. If
the web and worker roles share one image (P1), Poppler would land in the web image too. The plan
notes this as a trade-off to revisit when Poppler arrives.

## I3 — HTTP server options inside the image

| Option | How | For | Against |
|---|---|---|---|
| **A. FrankenPHP** (Caddy with PHP built in) | `dunglas/frankenphp:1.13.5-php8.4.27-*`, classic (non-worker) mode, one process | One process per container. Official Laravel support. Logs to stdout as JSON. `install-php-extensions` included. MIT; `php/frankenphp` active (pushed 2026-11-11, release v1.13.5 on 2026-11-05). Worker mode (Octane-style) is available later without changing images | Larger base (Debian **198 MB** compressed amd64; Alpine **66 MB**). PHP is ZTS (thread-safe build). Sends `Server: FrankenPHP Caddy` and, by default, `X-Powered-By` (both seen, below). Newer and less familiar than nginx |
| **B. nginx + php-fpm under supervisor** (the old platform) | `php:8.4.27-fpm-alpine` (35 MB) plus nginx and supervisor in one container | Familiar; smallest base | Two processes plus a supervisor inside one container (I1). The orchestrator can't see an fpm crash. More config to own |
| **C. php-fpm container + nginx sidecar** | Two containers per ECS task sharing a socket or port | One process per container | Two images to build, pin and smoke-test. Task wiring belongs to the Staging chunk, so P0-03 couldn't prove the real setup. Compose and CI services get more complex |
| D. `php artisan serve` | PHP's built-in server | Trivial | Single-threaded development server. **Rejected** |
| E. Octane (Swoole or RoadRunner) | Long-lived workers | Speed | State leaks between requests are a real risk while the codebase grows. **Not now**; FrankenPHP (A) can switch to worker mode later as its own decision |

**Prototype results (option A, Debian trixie variant):**
- Multi-stage: `composer:2.11.2` installs `--no-dev`, then the runtime is
  `dunglas/frankenphp:1.13.5-php8.4.27-trixie`, plus `install-php-extensions pdo_pgsql redis opcache
  intl pcntl`, running as uid 10001.
- Cold build (`--no-cache`, base images already pulled): **25 s** on the Mac. The Alpine variant
  took 35 s.
- Local image size, uncompressed in Docker Desktop: Debian **1.1 GB**, Alpine **534 MB**.
- In the container: `PHP 8.4.27 (cli) (ZTS)`; modules `Zend OPcache intl pcntl pdo_pgsql redis`;
  `uid=10001(app)`; `vendor/dedoc` and `vendor/pestphp` **absent**.
- Run against the local stack, with environment variables only and no `.env`:

  ```text
  HTTP/1.1 200 OK
  Server: FrankenPHP Caddy
  X-Powered-By: PHP/8.4.27
  {"data":{"status":"ok","checks":{"database":"ok","redis":"ok","storage":"ok"}}}
  ```

**Recommendation: A, FrankenPHP, on the Debian (glibc) variant, pinned by digest** (plan question P4
covers Debian vs Alpine). It is one process per container, it lets the same image run as web or
worker by changing only the command (P1), and its config is small enough to review in full. Alpine
is about a third of the compressed size, but it uses musl, which FrankenPHP's documentation warns can
be slower; the size only affects pull time, and that is cached.

## I4 — CI duration and layer caching without a registry

- **Measured locally:** about 25 s cold for the image (bases pulled). `npm run build` takes
  under 10 s today.
- **Estimated in CI** (GitHub's `ubuntu-24.04` runners are amd64 with 4 vCPU; my Mac is arm64):
  - First run: pull the bases (about 200 MB compressed for the Debian runtime plus composer), compile
    `redis` and `intl` (PECL/C, roughly a minute), composer install, then start the services.
    Expect **3–5 minutes**.
  - Warm run: **about 1–2 minutes**, with the layer cache below.
- **Caching without a registry:**
  - `docker/setup-buildx-action` (v4.4.1) and `docker/build-push-action` (v7.4.0), both Apache-2.0
    and active. Pinned by SHA in the plan, as the repository now enforces.
  - `cache-from: type=gha`, `cache-to: type=gha,mode=max`. This stores BuildKit layers in the GitHub
    Actions cache (10 GB per repository, shared with the composer and npm caches).
  - `load: true` puts the image into the runner's Docker for the smoke test; `push: false` means no
    registry (D4).
  - Layer order keeps the cache useful: extensions → `composer.json`/`composer.lock` → install →
    source. A code change rebuilds only the last layers.
- **Minutes:** about 5 jobs of a few minutes per push stays within the Free plan's monthly allowance
  for one developer. Durations will be reported in the review (as in P0-02, T7).

---

## Premises overturned or qualified

1. **The API does not boot without dev packages.** This is a P0-02 defect found by the prototype.
   `api/config/scramble.php:48` reads `OpenApiVersion::V3_1`, an enum from `dedoc/scramble`, which is
   a dev dependency. Laravel loads every config file at boot, so a `--no-dev` install fails:
   `composer dump-autoload` → `php artisan package:discover` → `Class "Dedoc\Scramble\OpenApiVersion"
   not found`. P0-02's CI didn't catch it because every job installs dev dependencies. **The fix**
   (plan S1): remove the key, since Scramble's own default is the same V3_1
   (`vendor/dedoc/scramble/src/GeneratorConfig.php:310`). The new image job and a test then keep it
   fixed. This is exactly what the image job is for.
2. **Phase 0 as written** (`PHASES.md`: Terraform, the first staging deploy, the restore rehearsal) is
   superseded by Pedram's decision of 2026-11-12. D7 rewrites it.
3. **TD-003 offered Laravel's `/up` as one option.** The old platform's load balancer used `/up`
   (`infra/ecs.tf:22`). Laravel's `/up` renders an HTML page and fires an event. A JSON route inside
   our own API is an alternative. Plan question P3.
4. **TD-004 named only `expose_php` for the version banner.** With FrankenPHP, the `Server: FrankenPHP
   Caddy` header must also go (prototype output above).
5. **One image for web and worker (D2)** means the worker's later system packages (Poppler, I2) also
   land in the web image, unless that is split when Poppler arrives. Noted, not decided now.
6. **"Configuration from environment variables only" (D2)** needs a guard. Laravel boots without
   `APP_KEY` or `DB_*` and fails only when they are first used. A container missing a required
   variable must refuse to start (D4's break-revert), so the image needs an explicit check at start.
