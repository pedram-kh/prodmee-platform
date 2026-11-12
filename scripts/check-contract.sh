#!/usr/bin/env bash
# Contract check (P0-02, D3/D4): regenerate the OpenAPI spec from the API code and the TypeScript
# client from the spec, then fail if either differs from what is committed.
# Used by the CI `contract` job and locally. Needs `composer install` in api/, `npm ci` in web/, and
# the local Postgres (docker compose up -d): Scramble checks model tables while exporting.
set -euo pipefail

root="$(cd "$(dirname "$0")/.." && pwd)"
paths=(api/openapi web/src/api/generated)

echo "==> api: composer openapi (Scramble)"
(cd "$root/api" && composer openapi --no-interaction)

echo "==> web: npm run api:generate (Orval)"
(cd "$root/web" && npm run --silent api:generate)

cd "$root"
# Compare the regenerated files with the index (what is committed or staged) and look for new,
# untracked files. In CI the index equals the pushed commit.
untracked="$(git ls-files --others --exclude-standard -- "${paths[@]}")"
if ! git diff --quiet -- "${paths[@]}" || [ -n "$untracked" ]; then
  echo
  echo "Contract check FAILED: the committed spec or client is not what the code generates."
  echo "Run scripts/check-contract.sh locally and commit the result."
  echo
  if [ -n "$untracked" ]; then echo "Untracked:"; echo "$untracked"; echo; fi
  git --no-pager diff --stat -- "${paths[@]}"
  git --no-pager diff -- "${paths[@]}"
  exit 1
fi

echo "Contract check passed: api/openapi and web/src/api/generated match the code."
