#!/usr/bin/env bash
# Fast-forward `main` to one commit (TD-008: main moves only by fast-forward, after a green CI run at
# that exact commit). The guard that was missing on 2026-12-04, when main was moved onto a2aff0e
# while its CI run had failed: this script asks GitHub for the CI runs of THAT commit and refuses
# unless the newest completed one concluded `success` (failure, cancelled, still running, or no run
# at all: refused). It also refuses anything that is not a fast-forward of origin/main.
#
# Usage: scripts/fast-forward-main.sh <full 40-character SHA>
# Then, in a checkout you do not switch: git fetch origin main:main (and show `0 0`).
set -euo pipefail

sha="${1:-}"
[[ "$sha" =~ ^[0-9a-f]{40}$ ]] || { echo "refused: give the full 40-character commit SHA" >&2; exit 2; }
repo="$(gh repo view --json nameWithOwner --jq .nameWithOwner)"

# The newest CI run at this exact commit, and its state.
run="$(gh run list -R "$repo" --workflow ci.yml --commit "$sha" --limit 1 \
  --json databaseId,status,conclusion,headSha --jq '.[0] // empty')"
[ -n "$run" ] || { echo "refused: no CI run at $sha" >&2; exit 1; }
status="$(jq -r .status <<<"$run")"
conclusion="$(jq -r .conclusion <<<"$run")"
id="$(jq -r .databaseId <<<"$run")"
head="$(jq -r .headSha <<<"$run")"
[ "$head" = "$sha" ] || { echo "refused: the run found is for $head, not $sha" >&2; exit 1; }
[ "$status" = "completed" ] || { echo "refused: CI run $id at $sha is $status, not completed" >&2; exit 1; }
[ "$conclusion" = "success" ] || { echo "refused: CI run $id at $sha concluded $conclusion, not success" >&2; exit 1; }

git fetch -q origin main
git merge-base --is-ancestor origin/main "$sha" || { echo "refused: $sha is not a fast-forward of origin/main" >&2; exit 1; }

echo "CI run $id at $sha: success. Fast-forwarding main."
git push origin "$sha:refs/heads/main"
