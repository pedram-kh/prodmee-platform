#!/usr/bin/env bash
# Smoke test of the API production image (P0-03, D4). The one definition, used by the CI job
# `image` and locally. Needs the Postgres, Redis and S3 services on the host ports of
# docker-compose.yml / phpunit.xml (5440, 6390, 9020): `docker compose up -d --wait` locally,
# service containers in CI.
#
#   scripts/smoke-image.sh <image> [--keep]
#
#   --keep   leave the web container running on http://127.0.0.1:8011 afterwards (P5 = A)
#
# Containers reach the services through host.docker.internal (mapped to the host gateway, so the
# same command works on Linux runners and Docker Desktop). Exits 1 on the first failed check.
set -euo pipefail

image="${1:?usage: scripts/smoke-image.sh <image> [--keep]}"
keep="${2:-}"
svc_host="host.docker.internal"
# Its own database, so the smoke test never shares prodmee_test with Pest (P1-01, S7).
smoke_db="${SMOKE_DB:-prodmee_smoke}"
web_port=8011
redis_down_port=8012
prefix="prodmee-smoke"

pass() { echo "PASS  $*"; }
fail() {
    echo "FAIL  $*" >&2
    exit 1
}

cleanup() {
    local names
    names=$(docker ps -aq --filter "name=^${prefix}-" || true)
    if [ "$keep" = "--keep" ]; then
        names=$(docker ps -aq --filter "name=^${prefix}-" | grep -v "$(docker ps -aq --filter "name=^${prefix}-web$")" || true)
    fi
    if [ -n "$names" ]; then
        # shellcheck disable=SC2086
        docker rm -f $names >/dev/null 2>&1 || true
    fi
}
trap cleanup EXIT
cleanup

# Settings for a container. Throwaway local values, identical to docker-compose.yml; nothing here
# is a secret. APP_KEY is generated per run. (Plain arrays only: macOS ships bash 3.2.)
app_key="base64:$(head -c 32 /dev/urandom | base64 | tr -d '\n')"
envs=(
    "APP_KEY=${app_key}"
    "APP_URL=http://127.0.0.1:${web_port}" "WEB_URL=http://127.0.0.1:5180"
    "DB_CONNECTION=pgsql" "DB_HOST=${svc_host}" "DB_PORT=5440"
    "DB_DATABASE=${smoke_db}" "DB_USERNAME=prodmee" "DB_PASSWORD=prodmee-local"
    "REDIS_CLIENT=phpredis" "REDIS_HOST=${svc_host}" "REDIS_PORT=6390"
    "CACHE_STORE=redis" "QUEUE_CONNECTION=redis" "SESSION_DRIVER=array"
    "FILESYSTEM_DISK=s3" "AWS_ACCESS_KEY_ID=prodmee" "AWS_SECRET_ACCESS_KEY=prodmee-local"
    "AWS_DEFAULT_REGION=us-east-1" "AWS_BUCKET=prodmee-test"
    "AWS_ENDPOINT=http://${svc_host}:9020" "AWS_USE_PATH_STYLE_ENDPOINT=true"
)

# run_args [NAME]: sets the global array `args` to the `docker run` options for the settings
# above, leaving out NAME if given.
run_args() {
    local drop="${1:-}" pair
    args=(--add-host "host.docker.internal:host-gateway")
    for pair in "${envs[@]}"; do
        if [ -n "$drop" ] && [ "${pair%%=*}" = "$drop" ]; then
            continue
        fi
        args+=(-e "$pair")
    done
}

wait_for_live() {
    local port="$1" name="$2"
    for _ in $(seq 1 60); do
        if curl -fsS -o /dev/null "http://127.0.0.1:${port}/api/v1/live" 2>/dev/null; then
            return 0
        fi
        if [ "$(docker inspect -f '{{.State.Running}}' "$name" 2>/dev/null)" != "true" ]; then
            docker logs "$name" >&2 || true
            fail "$name exited before answering /api/v1/live"
        fi
        sleep 1
    done
    docker logs "$name" >&2 || true
    fail "$name did not answer /api/v1/live within 60 s"
}

echo "== Image: ${image}"

# expect_refusal NAME LABEL MUST_MENTION [extra docker run options...]
# Starts the web role detached and requires it to exit by itself with code 64 within 20 s,
# naming MUST_MENTION. A container that keeps running fails the check instead of hanging it.
expect_refusal() {
    local name="$1" label="$2" mention="$3" code out
    shift 3
    docker run -d --name "$name" "$@" "$image" web >/dev/null
    for _ in $(seq 1 20); do
        if [ "$(docker inspect -f '{{.State.Running}}' "$name")" != "true" ]; then break; fi
        sleep 1
    done
    if [ "$(docker inspect -f '{{.State.Running}}' "$name")" = "true" ]; then
        out=$(docker logs "$name" 2>&1 | tail -5)
        fail "$label: the container started instead of refusing: $out"
    fi
    code=$(docker inspect -f '{{.State.ExitCode}}' "$name")
    out=$(docker logs "$name" 2>&1)
    docker rm -f "$name" >/dev/null
    [ "$code" = 64 ] || fail "$label: expected exit 64, got $code: $out"
    [[ "$out" == *"$mention"* ]] || fail "$label: the message does not name $mention: $out"
    [[ "$out" != *"${app_key}"* ]] || fail "$label: a setting value was printed"
    pass "$label refused (exit 64): $out"
}

# 1. A missing required setting stops the container (exit 64) and names the setting.
run_args APP_KEY
expect_refusal "${prefix}-no-key" "1. missing APP_KEY" "APP_KEY" "${args[@]}"

# 1c. Without WEB_URL, invitation links would point nowhere useful (P1-02, P14 = A).
run_args WEB_URL
expect_refusal "${prefix}-no-web-url" "1c. missing WEB_URL" "WEB_URL" "${args[@]}"

# 1b. APP_DEBUG on in production stops the container (exit 64) (condition C2).
run_args
expect_refusal "${prefix}-debug" "1b. APP_DEBUG=true with APP_ENV=production" "APP_DEBUG" \
    "${args[@]}" -e APP_ENV=production -e APP_DEBUG=true
# 1d. The same on staging (Staging S-01).
expect_refusal "${prefix}-debug-staging" "1d. APP_DEBUG=true with APP_ENV=staging" "APP_ENV=staging" \
    "${args[@]}" -e APP_ENV=staging -e APP_DEBUG=true

# 2. Migrations run as an explicit step, never on boot.
out=$(docker run --rm "${args[@]}" "$image" migrate 2>&1) || fail "2. migrate failed: $out"
pass "2. migrate: $(echo "$out" | tr '\n' ' ' | sed 's/  */ /g')"

# 3. Web role with every service up.
docker run -d --name "${prefix}-web" -p "127.0.0.1:${web_port}:8080" "${args[@]}" "$image" web >/dev/null
wait_for_live "$web_port" "${prefix}-web"

body=$(curl -fsS "http://127.0.0.1:${web_port}/api/v1/live")
[ "$body" = '{"data":{"status":"ok"}}' ] || fail "3. /api/v1/live body: $body"
pass "3. GET /api/v1/live -> 200 $body"

headers=$(curl -sS -D - -o /tmp/prodmee-smoke-health.json "http://127.0.0.1:${web_port}/api/v1/health")
body=$(cat /tmp/prodmee-smoke-health.json)
# TD-089: here-strings, not `echo … |`: under pipefail a reader that stops early (head -1, grep -q)
# can leave echo a broken pipe, which failed CI once and, inside `if`, would hide a found header.
status=$(head -1 <<< "$headers" | tr -d '\r')
[[ "$status" == *" 200"* ]] || fail "3. /api/v1/health status: $status $body"
[ "$body" = '{"data":{"status":"ok","checks":{"database":"ok","redis":"ok","storage":"ok"}}}' ] \
    || fail "3. /api/v1/health body: $body"
pass "3. GET /api/v1/health -> $status $body"

if grep -qi '^x-powered-by:' <<< "$headers"; then fail "3. X-Powered-By header present"; fi
if grep -qi '^server:' <<< "$headers"; then fail "3. Server header present"; fi
pass "3. no X-Powered-By and no Server header"

code=$(curl -sS -o /tmp/prodmee-smoke-me.json -w '%{http_code}' "http://127.0.0.1:${web_port}/api/v1/me")
body=$(cat /tmp/prodmee-smoke-me.json)
[ "$code" = 401 ] || fail "3. GET /api/v1/me without a token: expected 401, got $code $body"
[ "$body" = '{"error":{"code":"unauthenticated","message":"Sign in to continue."}}' ] \
    || fail "3. GET /api/v1/me without a token: body $body"
pass "3. GET /api/v1/me without a token -> 401 $body"

# 4. Web role with Redis pointed at a closed port: health 503 (redis failing), live still 200,
#    the reason is logged, and nothing leaks into the response (condition C1).
docker run -d --name "${prefix}-redis-down" -p "127.0.0.1:${redis_down_port}:8080" \
    "${args[@]}" -e REDIS_PORT=1 "$image" web >/dev/null
wait_for_live "$redis_down_port" "${prefix}-redis-down"

code=$(curl -sS -o /tmp/prodmee-smoke-health.json -w '%{http_code}' "http://127.0.0.1:${redis_down_port}/api/v1/health")
body=$(cat /tmp/prodmee-smoke-health.json)
[ "$code" = 503 ] || fail "4. /api/v1/health with Redis down: expected 503, got $code $body"
[ "$body" = '{"data":{"status":"failing","checks":{"database":"ok","redis":"failing","storage":"ok"}}}' ] \
    || fail "4. /api/v1/health body with Redis down: $body"
pass "4. GET /api/v1/health with Redis down -> 503 $body"

for needle in host.docker.internal 127.0.0.1 prodmee-local Exception refused "${app_key}"; do
    [[ "$body" != *"$needle"* ]] || fail "4. the response leaks '$needle'"
done
pass "4. no host, password or exception message in the response"

code=$(curl -sS -o /dev/null -w '%{http_code}' "http://127.0.0.1:${redis_down_port}/api/v1/live")
[ "$code" = 200 ] || fail "4. /api/v1/live with Redis down: expected 200, got $code"
pass "4. GET /api/v1/live with Redis down -> 200"

logs=$(docker logs "${prefix}-redis-down" 2>&1)
log_line=$(grep 'Health check failed' <<< "$logs" | grep '"check":"redis"' | head -1 || true)
[ -n "$log_line" ] || fail "4. 'Health check failed' for redis not found in docker logs"
pass "4. docker logs: $(echo "$log_line" | cut -c1-160)"
docker rm -f "${prefix}-redis-down" >/dev/null

# 5. Worker role runs Horizon (P1-05, D8) and keeps running.
docker run -d --name "${prefix}-worker" "${args[@]}" "$image" worker >/dev/null
sleep 5
[ "$(docker inspect -f '{{.State.Running}}' "${prefix}-worker")" = "true" ] || {
    docker logs "${prefix}-worker" >&2
    fail "5. worker stopped within 5 s"
}
status=""
for _ in $(seq 1 20); do
    status=$(docker run --rm "${args[@]}" "$image" artisan horizon:status 2>&1 || true)
    [[ "$status" == *"running"* ]] && break
    sleep 1
done
[[ "$status" == *"running"* ]] || { docker logs "${prefix}-worker" >&2; fail "5. Horizon is not running: $status"; }
pass "5. worker running Horizon after 5 s: $(echo "$status" | tr -s ' ' | tail -1)"

# 5b. The worker processes an image end to end (P1-04 C3): files:check-worker queues a JPEG with an
# EXIF orientation; the running worker decodes it with GD and writes a WebP variant to storage.
out=$(docker run --rm "${args[@]}" "$image" artisan files:check-worker --timeout=30 2>&1) || {
    docker logs "${prefix}-worker" >&2
    fail "5b. the worker did not process an image: $out"
}
pass "5b. worker processed an image (images supervisor): ${out}"

# 5e. CH-006 (TD-037): a Sícala reply longer than PHP's 30 s web limit ends cleanly through the real web
# server. Staging mode with a throwaway fixed code (CH-005) and the scripted model (SICALA_FAKE_SCRIPT)
# answering after 35 s; the running worker issues the sign-in code. Never a real model or key.
sicala_port=8013
fake_dir=$(mktemp -d)
printf '%s' '{"rules":[{"match":"smoke-long","turns":[{"pause":35,"blocks":[{"text":"Done after a long wait."}]}]}]}' > "${fake_dir}/fake.json"
chmod 0755 "$fake_dir"; chmod 0644 "${fake_dir}/fake.json"
docker run --rm "${args[@]}" "$image" artisan sicala:prices >/dev/null 2>&1 || fail "5e. sicala:prices failed"
smoke_email="smoke-$(date +%s)@example.test"
docker run --rm "${args[@]}" "$image" artisan user:create --email="$smoke_email" --name="Smoke" >/dev/null 2>&1 || fail "5e. user:create failed"
docker run -d --name "${prefix}-sicala" -p "127.0.0.1:${sicala_port}:8080" "${args[@]}" \
    -e APP_ENV=staging -e AUTH_FIXED_CODE=482913 -e ANTHROPIC_API_KEY=sk-ant-smoke-not-a-real-key \
    -e SICALA_FAKE_SCRIPT=/fake/fake.json -v "${fake_dir}:/fake:ro" "$image" web >/dev/null
wait_for_live "$sicala_port" "${prefix}-sicala"
base="http://127.0.0.1:${sicala_port}/api/v1"
curl -fsS -o /dev/null -X POST "$base/auth/login-code" -H 'Content-Type: application/json' -d "{\"email\":\"$smoke_email\"}" || fail "5e. login-code refused"
token=""
for _ in $(seq 1 20); do
    sleep 1
    token=$(curl -sS -X POST "$base/auth/login" -H 'Content-Type: application/json' -H 'Accept: application/json' \
        -d "{\"email\":\"$smoke_email\",\"code\":\"482913\"}" | sed -n 's/.*"token":"\([^"]*\)".*/\1/p')
    [ -n "$token" ] && break
done
[ -n "$token" ] || { docker logs "${prefix}-worker" >&2; fail "5e. could not sign in with the fixed code"; }
conv=$(curl -fsS -X POST "$base/me/sicala/conversations" -H "Authorization: Bearer $token" -H 'Accept: application/json' | sed -n 's/.*"id":"\([^"]*\)".*/\1/p')
[ -n "$conv" ] || fail "5e. could not open a conversation"
started=$(date +%s)
body=$(curl -sS -N --max-time 120 -X POST "$base/me/sicala/conversations/$conv/messages" -H "Authorization: Bearer $token" \
    -H 'Content-Type: application/json' -H 'Accept: text/event-stream' -d '{"text":"smoke-long"}' || true)
took=$(( $(date +%s) - started ))
rm -rf "$fake_dir"
grep -q 'event: message.end' <<< "$body" && ! grep -q 'event: error' <<< "$body" || {
    docker logs "${prefix}-sicala" 2>&1 | tail -20 >&2
    fail "5e. a ${took} s Sícala reply did not end cleanly (PHP's time limit?)"
}
[ "$took" -gt 30 ] || fail "5e. the scripted reply took ${took} s, not more than 30 s"
pass "5e. a Sícala reply of ${took} s ended cleanly through the web server (past PHP's 30 s web limit)"
docker rm -f "${prefix}-sicala" >/dev/null
docker rm -f "${prefix}-worker" >/dev/null

# 5c. Every scheduled command runs in the image in --dry-run (P1-05, C5), and the schedule names them.
for cmd in "files:prune" "auth:prune" "notifications:prune" "jobs:prune-failed"; do
    out=$(docker run --rm "${args[@]}" "$image" artisan $cmd --dry-run 2>&1) || fail "5c. $cmd --dry-run failed: $out"
    [[ "$out" == *"Dry run"* ]] || fail "5c. $cmd --dry-run did not say so: $out"
done
list=$(docker run --rm "${args[@]}" "$image" artisan schedule:list 2>&1) || fail "5c. schedule:list failed: $list"
for cmd in "scheduler:heartbeat" "files:prune" "auth:prune" "notifications:prune" "jobs:prune-failed"; do
    [[ "$list" == *"$cmd"* ]] || fail "5c. the schedule does not name $cmd: $list"
done
pass "5c. the four prune commands run in --dry-run; schedule:list names them and the heartbeat"

# 5d. Two scheduler containers run a task once, not twice (C5): both run schedule:work; the heartbeat
# (every minute, onOneServer) counts its runs per minute in Redis. Wait past a minute boundary.
docker run -d --name "${prefix}-scheduler-1" "${args[@]}" "$image" scheduler >/dev/null
docker run -d --name "${prefix}-scheduler-2" "${args[@]}" "$image" scheduler >/dev/null
sleep $((60 - $(date +%S | sed 's/^0//') + 15))
for n in 1 2; do
    [ "$(docker inspect -f '{{.State.Running}}' "${prefix}-scheduler-$n")" = "true" ] || {
        docker logs "${prefix}-scheduler-$n" >&2
        fail "5d. scheduler $n stopped"
    }
done
beats=$(docker run --rm "${args[@]}" "$image" artisan scheduler:heartbeat --show=3 2>&1 | tail -1)
[[ "$beats" =~ :1[,}] ]] || fail "5d. no heartbeat in the last 3 minutes: $beats"
[[ ! "$beats" =~ :[2-9] ]] || fail "5d. a task ran more than once in a minute with two schedulers: $beats"
pass "5d. two scheduler containers, one run per minute: $beats"
docker rm -f "${prefix}-scheduler-1" "${prefix}-scheduler-2" >/dev/null

# 6. Image facts: non-root, no inherited HEALTHCHECK, no dev packages, no log files inside.
exts=$(docker run --rm --entrypoint php "$image" -r 'echo json_encode(["gd" => extension_loaded("gd"), "webp" => function_exists("gd_info") && (gd_info()["WebP Support"] ?? false), "jpeg" => function_exists("gd_info") && (gd_info()["JPEG Support"] ?? false), "png" => function_exists("gd_info") && (gd_info()["PNG Support"] ?? false), "exif" => extension_loaded("exif"), "pcntl" => extension_loaded("pcntl"), "posix" => extension_loaded("posix")]);')
[ "$exts" = '{"gd":true,"webp":true,"jpeg":true,"png":true,"exif":true,"pcntl":true,"posix":true}' ] || fail "6. image extensions: $exts"
pass "6. gd (JPEG, PNG, WebP), exif, pcntl and posix loaded: $exts"
# P2-06 C-S3 (D-C4): the worker's PDF tools, their pinned version, and prlimit for their limits.
pdf=$(docker run --rm --entrypoint sh "$image" -c 'for t in pdfinfo pdftotext pdftoppm pdfseparate pdfunite; do $t -v 2>&1 | head -1; done; [ -x /usr/bin/prlimit ] && echo prlimit' | tr '\n' ' ')
case "$pdf" in
    *"pdfinfo version 25.03.0"*"pdftotext version 25.03.0"*"pdftoppm version 25.03.0"*"pdfseparate version 25.03.0"*"pdfunite version 25.03.0"*prlimit*) pass "6. poppler-utils and prlimit: $pdf" ;;
    *) fail "6. poppler-utils 25.03.0 or prlimit missing: $pdf" ;;
esac

uid=$(docker run --rm --entrypoint id "$image" -u)
[ "$uid" != 0 ] || fail "6. the image runs as root"
pass "6. runs as uid $uid"
healthcheck=$(docker image inspect -f '{{json .Config.Healthcheck}}' "$image")
case "$healthcheck" in
    null | *'"NONE"'*) pass "6. no HEALTHCHECK in the image ($healthcheck)" ;;
    *) fail "6. the image has a HEALTHCHECK: $healthcheck" ;;
esac
dev=$(docker run --rm --entrypoint sh "$image" -c 'for d in pestphp/pest larastan/larastan dedoc/scramble laravel/pint mockery/mockery; do [ -e "vendor/$d" ] && echo "$d"; done; true')
[ -z "$dev" ] || fail "6. dev packages in the image: $dev"
pass "6. no dev packages in vendor/"
stray=$(docker run --rm --entrypoint sh "$image" -c 'cd /app && for f in .env .env.example .env.production docker Dockerfile .dockerignore; do [ -e "$f" ] && echo "$f"; done; true')
[ -z "$stray" ] || fail "6. files that must not be in /app: $stray"
pass "6. no .env, .env.example or docker/ build folder in /app"
logs_in_container=$(docker exec "${prefix}-web" sh -c 'ls storage/logs | grep -v "^\.gitignore$" || true')
[ -z "$logs_in_container" ] || fail "6. log files written inside the container: $logs_in_container"
pass "6. no log files inside the container (LOG_CHANNEL=stderr)"

if [ "$keep" = "--keep" ]; then
    echo "== Kept: ${prefix}-web on http://127.0.0.1:${web_port} (stop: docker rm -f ${prefix}-web)"
fi
echo "== Image smoke test passed."
