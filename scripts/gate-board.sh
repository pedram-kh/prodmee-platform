#!/usr/bin/env bash
# The full gate board (STANDARDS §4.3), for a chunk's <chunk>-gate-board.txt:
#   scripts/gate-board.sh > docs/reviews/<chunk>-gate-board.txt
#
# Evidence is never discarded (P1-05 review A1):
# - every gate's complete output is kept in .gate-board/<time>/NN-<gate>.log;
# - the end-to-end gates print their whole Playwright output (list reporter) into the board;
# - any other gate prints its result lines when it passes, and its whole output when it fails;
# - `npm run e2e` keeps each run's log, results and failure traces in web/test-results/runs/.
set -u
cd "$(dirname "$0")/.." || exit 1
root=$(pwd)
logs="$root/.gate-board/$(date -u +%Y-%m-%dT%H-%M-%SZ)"
mkdir -p "$logs"

# Node from web/.nvmrc, in this shell (a subshell's `nvm use` would not last).
export NVM_DIR="${NVM_DIR:-$HOME/.nvm}"
# shellcheck disable=SC1091
[ -s "$NVM_DIR/nvm.sh" ] && . "$NVM_DIR/nvm.sh" && nvm use "$(cat web/.nvmrc)" >/dev/null
echo "node $(node -v), npm $(npm -v)"
echo "full logs: ${logs#"$root"/}"
echo

n=0
# gate <dir or ""> <result-line pattern, or "ALL"> <command…>
gate() {
    local dir="$1" pattern="$2"
    shift 2
    n=$((n + 1))
    local name log status
    name=$(printf '%02d-%s' "$n" "$(echo "$*" | tr -cs 'A-Za-z0-9' '-' | cut -c1-40)")
    log="$logs/$name.log"
    echo "\$ ${dir:+cd $dir && }$*"
    (
        if [ -n "$dir" ]; then cd "$dir" || exit 1; fi
        eval "$*"
    ) >"$log" 2>&1
    status=$?
    sed -i.bak $'s/\x1b\\[[0-9;]*m//g' "$log" && rm -f "$log.bak"
    if [ "$pattern" = ALL ] || [ "$status" -ne 0 ]; then
        cat "$log"
    else
        grep -aE "$pattern" "$log"
    fi
    echo "exit=$status"
    echo
}

gate "" '.' 'git rev-parse --short HEAD && git status --short | grep -v "^[AM]  " | head; true'
gate api 'Tests:|Duration' composer test
gate api 'OK|ERROR' composer analyse
gate api 'result' composer format:check
gate api 'advisor|vulnerab' composer audit --no-dev
gate web 'added|ERR' npm ci
gate web 'vue-tsc|error' npm run typecheck
gate web 'eslint|error|warning' npm run lint
gate web 'Prettier|warn' npm run format:check
gate web 'Test Files|Tests ' npm run test
gate web 'i18n' npm run i18n:check
# Production npm audit with listed exceptions (P2-03, TD-006): fails on any advisory not listed in
# web/audit-exceptions.json or past its review date; prints each exception applied.
gate web 'audit:check|exception' npm run audit:check
gate "" 'passed|FAILED' scripts/check-contract.sh
gate web ALL npm run e2e
gate web ALL npm run e2e:dev
gate "" 'PASS|FAIL|==' scripts/smoke-web.sh
gate "" 'naming to|ERROR' docker build -t prodmee-api:local api/
gate "" 'PASS|FAIL|==' scripts/smoke-image.sh prodmee-api:local
# shellcheck disable=SC2016 # expanded by eval, in the repository root
gate "" 'actionlint' 'docker run --rm -v "$PWD":/repo --workdir /repo rhysd/actionlint:1.7.12 -color=false && echo actionlint-ok'
