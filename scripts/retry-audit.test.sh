#!/usr/bin/env bash
# Self-test of scripts/retry-audit.sh (ruling R3, 2026-12-05), with fake audits:
#   - a download failure (composer's HTTP 502, npm's exit 75) twice, then success: passes, 3 runs;
#   - a download failure every time: fails after 4 runs (three retries);
#   - a finding (exit 1): fails at once, 1 run, never retried;
#   - exit 100 without a network message, and a 4xx: fail at once, 1 run.
# Run by the CI `api` job.
set -euo pipefail
here="$(cd "$(dirname "$0")" && pwd)"
retry="$here/retry-audit.sh"
work="$(mktemp -d)"
trap 'rm -rf "$work"' EXIT
export RETRY_AUDIT_PAUSE=0

# fake <name> <script body>: an executable that counts its runs in $work/<name>.count.
fake() {
  printf '#!/usr/bin/env bash\nn=$(( $(cat "%s/%s.count" 2>/dev/null || echo 0) + 1 ))\necho $n > "%s/%s.count"\n%s\n' \
    "$work" "$1" "$work" "$1" "$2" > "$work/$1"
  chmod +x "$work/$1"
}
runs() { cat "$work/$1.count"; }

composer502='echo "The \"https://packagist.org/api/security-advisories/\" file could not be downloaded (HTTP/2 502 )"; exit 100'
fake flaky "if [ \$n -le 2 ]; then $composer502; fi; echo 'No security vulnerability advisories found.'"
fake npmflaky "if [ \$n -le 2 ]; then echo 'audit:check DOWNLOAD FAILED: (E503)'; exit 75; fi; exit 0"
fake down "$composer502"
fake finding 'echo "Found 1 security vulnerability advisory affecting 1 package"; exit 1'
fake other100 'echo "Your lock file is not up to date"; exit 100'
fake notfound 'echo "file could not be downloaded (HTTP/2 404 )"; exit 100'

fail() { echo "FAIL: $1"; exit 1; }
"$retry" "$work/flaky" > /dev/null 2>&1 || fail "a composer 502 twice then success did not pass"
[ "$(runs flaky)" = 3 ] || fail "flaky ran $(runs flaky) times, not 3"
"$retry" "$work/npmflaky" > /dev/null 2>&1 || fail "an npm download failure twice then success did not pass"
[ "$(runs npmflaky)" = 3 ] || fail "npmflaky ran $(runs npmflaky) times, not 3"
if "$retry" "$work/down" > /dev/null 2>&1; then fail "a download failure every time passed"; fi
[ "$(runs down)" = 4 ] || fail "down ran $(runs down) times, not 4 (three retries)"
for name in finding other100 notfound; do
  if "$retry" "$work/$name" > /dev/null 2>&1; then fail "$name passed"; fi
  [ "$(runs $name)" = 1 ] || fail "$name ran $(runs $name) times; it must never be retried"
done
set +e; "$retry" "$work/finding" > /dev/null 2>&1; code=$?; set -e
[ "$code" = 1 ] || fail "a finding exited $code, not 1"
echo "retry-audit self-test: PASS (download failures retried up to three times; a finding, a 4xx and other errors never)"
