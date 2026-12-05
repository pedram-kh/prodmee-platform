#!/usr/bin/env bash
# Run a dependency audit and retry it ONLY when the advisories could not be DOWNLOADED (Pedram's
# ruling R3, 2026-12-05; on 2026-12-01 main's CI run at 97d8f4e failed on Packagist's HTTP 502).
# A download failure is:
#   - exit 75 (web/scripts/audit-check.ts: npm could not download the advisories), or
#   - exit 100 from `composer audit` with a network message: "could not be downloaded (HTTP/… 5xx)",
#     "curl error … while downloading", "Could not resolve host", or a time-out.
# Anything else (exit 1 = a finding, a 4xx, any other error) is returned at once and never retried.
# A finding never passes. At most three retries, with a pause (RETRY_AUDIT_PAUSE seconds, default 30).
#
#   scripts/retry-audit.sh composer audit --no-dev --abandoned=report
#   scripts/retry-audit.sh node scripts/audit-check.ts
set -uo pipefail

retries=3
pause="${RETRY_AUDIT_PAUSE:-30}"
network='could not be downloaded \(HTTP/[0-9.]+ 5[0-9]{2}|curl error [0-9]+ while downloading|Could not resolve host|[Tt]imed out'
out="$(mktemp)"
trap 'rm -f "$out"' EXIT

attempt=1
while :; do
  "$@" 2>&1 | tee "$out"
  code=${PIPESTATUS[0]}
  [ "$code" -eq 0 ] && exit 0
  download=no
  if [ "$code" -eq 75 ]; then
    download=yes
  elif [ "$code" -eq 100 ] && grep -Eq "$network" "$out"; then
    download=yes
  fi
  if [ "$download" = no ]; then
    exit "$code"
  fi
  if [ "$attempt" -gt "$retries" ]; then
    echo "retry-audit: the advisories could not be downloaded after $attempt attempts; failing (exit $code)" >&2
    exit "$code"
  fi
  echo "retry-audit: the advisories could not be downloaded (attempt $attempt, exit $code); retrying in ${pause}s" >&2
  sleep "$pause"
  attempt=$((attempt + 1))
done
