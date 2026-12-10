#!/usr/bin/env bash
# Smoke test of the web image (PROD-COMPOSE-01). Used by the CI job `image` and locally.
#
#   scripts/smoke-web-image.sh <image>                 # ~2 minutes (one 75 s silent stream)
#   WEB_SMOKE_LONG=1 scripts/smoke-web-image.sh <image> # also a 280 s stream (Sícala's full turn)
#
# Proves, against a stand-in API (scripts/web-image-stub.mjs): every path staging's CloudFront sends to
# the API reaches it (taken from infra/terraform/staging/edge.tf), the app's routes do not; the same
# security headers as CloudFront, the CSP equal to staging's and to the page's own; the client address
# taken only from a trusted proxy; streamed chunks arrive as they are sent, past nginx's default 60 s;
# caching; the start script's refusals; the unprivileged user.
set -euo pipefail

image=${1:?usage: smoke-web-image.sh <image>}
root="$(cd "$(dirname "$0")/.." && pwd)"
edge="$root/infra/terraform/staging/edge.tf"
node_image="node:26-alpine@sha256:86e5f875d14818ce8131f24a3e8936c20694140045b8f03b645e60534852424e"
storage="https://files.smoke.example"
net="prodmee-web-smoke-$$"
port=${WEB_SMOKE_PORT:-18091}
base="http://127.0.0.1:${port}"

pass() { echo "PASS  $*"; }
fail() {
    echo "FAIL  $*" >&2
    exit 1
}
cleanup() {
    docker rm -f "$net-stub" "$net-web" "$net-web2" >/dev/null 2>&1 || true
    docker network rm "$net" >/dev/null 2>&1 || true
}
trap cleanup EXIT
[ -n "${WEB_SMOKE_KEEP:-}" ] && trap - EXIT

docker network create "$net" >/dev/null
docker run -d --name "$net-stub" --network "$net" --network-alias api \
    -v "$root/scripts/web-image-stub.mjs:/stub.mjs:ro" "$node_image" node /stub.mjs >/dev/null
# The stand-in is also the one trusted proxy (as Traefik would be); the host's own requests are not.
stub_ip=$(docker inspect -f "{{(index .NetworkSettings.Networks \"$net\").IPAddress}}" "$net-stub")
docker run -d --name "$net-web" --network "$net" -p "127.0.0.1:${port}:8080" \
    -e STORAGE_ORIGIN="$storage" -e TRUSTED_PROXY_RANGES="${stub_ip}/32" "$image" >/dev/null
for _ in $(seq 1 30); do
    curl -fsS -o /dev/null "$base/nginx-health" 2>/dev/null && break
    sleep 1
done
curl -fsS -o /dev/null "$base/nginx-health" || fail "the web container did not start: $(docker logs "$net-web" 2>&1 | tail -5)"
for _ in $(seq 1 30); do docker exec "$net-stub" node -e "fetch('http://127.0.0.1:8080/').then(()=>process.exit(0),()=>process.exit(1))" 2>/dev/null && break; sleep 1; done
pass "started: $(docker logs "$net-web" 2>&1 | grep 'prodmee-web:' | tail -1)"

user=$(docker exec "$net-web" id -u)
[ "$user" != 0 ] || fail "nginx runs as root"
pass "runs as uid $user (not root)"

# --- Routes: every path pattern CloudFront sends to the API, from staging's own configuration.
patterns=$(grep -oE 'path_pattern *= *"[^"]+"' "$edge" | sed -E 's/.*"(.*)"/\1/')
[ -n "$patterns" ] || fail "no path_pattern found in $edge"
for pattern in $patterns; do
    [[ "$pattern" == */\* ]] || fail "path pattern $pattern is not a prefix (…/*); extend this test"
    prefix=${pattern%\*}
    grep -qF "location ^~ ${prefix} {" "$root/web/docker/nginx.conf" || fail "web/docker/nginx.conf does not proxy ${prefix}"
    for path in "${prefix}v1/live" "${prefix}v1/public/calendar/abc123.ics" "${prefix}v1/public/showcase/x" "${prefix}x.json"; do
        body=$(curl -fsS "$base$path") || fail "GET $path"
        [ "$(jq -r .upstream <<<"$body")" = api ] || fail "GET $path did not reach the API: $body"
        [ "$(jq -r .path <<<"$body")" = "$path" ] || fail "GET $path reached the API as $(jq -r .path <<<"$body")"
    done
    pass "CloudFront's $pattern -> the API (4 paths, the calendar feed's .ics included)"
done
proxied=$(grep -cE '^\s*location \^~ /api/' "$root/web/docker/nginx.conf")
[ "$proxied" = "$(wc -w <<<"$patterns" | tr -d ' ')" ] || fail "nginx proxies a different number of prefixes than CloudFront"
for path in /projects/abc /apix /api; do
    body=$(curl -fsS "$base$path")
    [[ "$body" == *'<div id="app">'* ]] || fail "GET $path is not the app"
done
pass "app routes (/projects/abc, /apix, /api) -> the app, not the API"

# --- Headers: the values CloudFront's response headers policy sets.
headers=$(curl -fsSI "$base/projects/abc" | tr -d '\r')
api_headers=$(curl -fsSI "$base/api/v1/live" | tr -d '\r')
max_age=$(grep -oE 'access_control_max_age_sec *= *[0-9]+' "$edge" | grep -oE '[0-9]+$')
frame=$(grep -oE 'frame_option *= *"[A-Z]+"' "$edge" | sed -E 's/.*"(.*)"/\1/')
referrer=$(grep -oE 'referrer_policy *= *"[a-z-]+"' "$edge" | sed -E 's/.*"(.*)"/\1/')
robots=$(grep -A1 '"X-Robots-Tag"' "$edge" | grep -oE 'value *= *"[^"]+"' | sed -E 's/.*"(.*)"/\1/')
for set in "$headers" "$api_headers"; do
    grep -qix "strict-transport-security: max-age=${max_age}" <<<"$set" || fail "HSTS is not max-age=${max_age}"
    grep -qix "x-frame-options: ${frame}" <<<"$set" || fail "X-Frame-Options is not ${frame}"
    grep -qix "x-content-type-options: nosniff" <<<"$set" || fail "no nosniff"
    grep -qix "referrer-policy: ${referrer}" <<<"$set" || fail "Referrer-Policy is not ${referrer}"
    grep -qix "x-robots-tag: ${robots}" <<<"$set" || fail "X-Robots-Tag is not ${robots}"
    grep -qi "^content-security-policy: .*frame-ancestors 'none'" <<<"$set" || fail "no CSP with frame-ancestors"
done
[ "$(grep -ci '^x-frame-options:' <<<"$api_headers")" = 1 ] || fail "the API's own X-Frame-Options was not hidden"
[ "$(grep -ci '^x-robots-tag:' <<<"$api_headers")" = 1 ] || fail "the API's own X-Robots-Tag was not hidden"
pass "headers as CloudFront's policy (HSTS ${max_age}, ${frame}, nosniff, ${referrer}, ${robots}, CSP) on the app and the API"
curl -fsS "$base/robots.txt" | grep -qx 'Disallow: /' || fail "robots.txt does not disallow everything"
pass "robots.txt: Disallow: /"

# --- CSP: the header equals the page's meta tag (+ frame-ancestors), and equals staging's CloudFront policy.
"$root/scripts/check-csp-parity.sh" --origin "$base" "$storage"
edge_csp=$(awk '/csp = join\("; ", \[/,/\]\)/' "$edge" | grep -oE '"[^"]+"' | sed 1d | tr -d '"' \
    | sed "s#\${local.storage_origin}#${storage}#g" | paste -sd ';' - | sed 's/;/; /g')
meta=$(curl -fsS "$base/index.html" | grep -oE '<meta http-equiv="Content-Security-Policy" content="[^"]+"' \
    | sed -e 's/^.*content="//' -e 's/"$//' -e "s/&#39;/'/g")
"$root/scripts/check-csp-parity.sh" "$edge_csp" "$meta" "$storage" >/dev/null \
    || fail "the policy differs from staging's CloudFront policy: $("$root/scripts/check-csp-parity.sh" "$edge_csp" "$meta" "$storage")"
pass "the CSP equals staging's CloudFront policy (edge.tf) with this storage origin"

# --- Caching and the SPA fallback.
asset=$(curl -fsS "$base/" | grep -oE '/assets/[^"]+\.js' | head -1)
grep -qi '^cache-control: public, max-age=31536000, immutable' <<<"$(curl -fsSI "$base$asset" | tr -d '\r')" \
    || fail "$asset is not cached for a year"
pass "hashed asset $asset: cached a year, immutable"
grep -qix 'cache-control: no-cache' <<<"$headers" || fail "the entry page may be cached"
pass "entry page: no-cache"
[ "$(curl -s -o /dev/null -w '%{http_code}' "$base/assets/missing.js")" = 404 ] || fail "a missing asset is not 404"
[ "$(curl -s -o /dev/null -w '%{http_code}' "$base/missing.png")" = 404 ] || fail "a missing file is not 404"
pass "missing files: 404 (no app page in their place)"

# --- The client address: believed only from the trusted proxy range.
from_trusted=$(docker exec "$net-stub" node -e "fetch('http://$net-web:8080/api/v1/live',{headers:{'X-Forwarded-For':'198.51.100.23'}}).then(r=>r.json()).then(j=>console.log(j.forwardedFor))")
[ "$from_trusted" = 198.51.100.23 ] || fail "a trusted proxy's client address was not passed on: $from_trusted"
from_outside=$(curl -fsS -H 'X-Forwarded-For: 198.51.100.99' "$base/api/v1/live" | jq -r .forwardedFor)
[ "$from_outside" != 198.51.100.99 ] || fail "an untrusted caller set the client address"
docker run -d --name "$net-web2" --network "$net" -e STORAGE_ORIGIN="$storage" "$image" >/dev/null
sleep 2
from_untrusted=$(docker exec "$net-stub" node -e "fetch('http://$net-web2:8080/api/v1/live',{headers:{'X-Forwarded-For':'198.51.100.23'}}).then(r=>r.json()).then(j=>console.log(j.forwardedFor))")
[ "$from_untrusted" != 198.51.100.23 ] || fail "with no trusted range, a forwarded address was believed"
pass "client address: taken from the trusted range only; forged ones replaced"

# --- Streaming: chunks arrive as they are sent, and a silence beyond nginx's default 60 s survives.
timing=$("$root/scripts/stream-timing.py" "$base/api/v1/stub/stream?chunks=5&gap=1&bare=1")
first=$(head -1 <<<"$timing" | cut -d' ' -f1)
last=$(tail -1 <<<"$timing" | cut -d' ' -f1)
[ "$(wc -l <<<"$timing" | tr -d ' ')" = 5 ] || fail "not 5 chunks: $timing"
awk -v f="$first" -v l="$last" 'BEGIN { exit !(f < 1.5 && l - f >= 3.5) }' || fail "chunks were held back: $timing"
pass "stream (no X-Accel-Buffering from the API): 5 chunks, 1 s apart, arrived at $(cut -d' ' -f1 <<<"$timing" | paste -sd' ' -) s"
silent=$("$root/scripts/stream-timing.py" "$base/api/v1/stub/stream?chunks=1&silence=75&bare=1") || fail "a 75 s silent stream was cut"
pass "stream: one chunk after 75 s of silence arrived at $(cut -d' ' -f1 <<<"$silent") s"
if [ "${WEB_SMOKE_LONG:-0}" = 1 ]; then
    long=$("$root/scripts/stream-timing.py" "$base/api/v1/stub/stream?chunks=21&gap=14&bare=1") || fail "the 280 s stream was cut"
    [ "$(wc -l <<<"$long" | tr -d ' ')" = 21 ] || fail "the 280 s stream lost chunks"
    pass "stream: 21 chunks over $(tail -1 <<<"$long" | cut -d' ' -f1) s (Sícala's 270 s turn)"
fi

# --- Refusals at start.
for bad in "" "https://x.example/path" 'https://x.example";' "ftp://x.example"; do
    code=0
    docker run --rm -e STORAGE_ORIGIN="$bad" "$image" >/dev/null 2>&1 || code=$?
    [ "$code" = 64 ] || fail "STORAGE_ORIGIN='$bad' was not refused (exit $code)"
done
code=0
docker run --rm -e STORAGE_ORIGIN="$storage" -e TRUSTED_PROXY_RANGES="0.0.0.0/0;" "$image" >/dev/null 2>&1 || code=$?
[ "$code" = 64 ] || fail "a malformed TRUSTED_PROXY_RANGES was not refused (exit $code)"
pass "refused at start: no, or a malformed, storage origin; a malformed trusted range"

echo "== Web image smoke test passed."
