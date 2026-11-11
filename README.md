# Prodmee platform

One platform, three doors (Slate, Content, Crew) for film and TV production companies, writers and
crew. Start with [`CLAUDE.md`](CLAUDE.md) and [`docs/KB-INDEX.md`](docs/KB-INDEX.md).

```
api/     Laravel 13 API (PHP 8.4), served under /api/v1
web/     Vue 3 + TypeScript web app
infra/   Terraform (arrives in P0-03)
docs/    specs, process, reviews, runbooks
```

## Local setup

Needs Docker, PHP 8.4 with the `pdo_pgsql` and `redis` extensions, Composer, and Node 26 (`web/.nvmrc`).
The web install is `nvm use && npm ci`: `web/.npmrc` sets `engine-strict`, so the wrong Node version fails
loudly instead of rewriting `package-lock.json`.

```bash
docker compose up -d                                   # Postgres 5440, Redis 6390, S3 (SeaweedFS) 9020, Mailpit 1030/8030
cd api && composer install
cp .env.example .env && php artisan key:generate       # once; tooling never edits .env
php artisan serve --port=8010                          # API on http://localhost:8010/api/v1/health
cd web && nvm use && npm ci && npm run dev            # web on http://localhost:5180 (npm ci, never npm install)
```

All checks: see `CLAUDE.md` §7.
