#!/usr/bin/env bash
# Smoke test of the web production build (P0-03, D3/D4; serving ruling P2 = A). Used by the CI job
# `image` and locally. Needs `npm ci` in web/.
#
# In AWS the build is served by S3 + CloudFront; here `vite preview` serves dist/ only so the build
# output can be checked: the page, a hashed asset, and the SPA fallback for deep links.
set -euo pipefail

root="$(cd "$(dirname "$0")/.." && pwd)"
port=5190
base="http://127.0.0.1:${port}"

pass() { echo "PASS  $*"; }
fail() {
    echo "FAIL  $*" >&2
    exit 1
}

cd "$root/web"

echo "== npm run build"
npm run build || fail "npm run build"
[ -f dist/index.html ] || fail "dist/index.html missing"
pass "build: $(find dist -type f | wc -l | tr -d ' ') files in dist/"

# Content-Security-Policy in the built page (P1-01, C1): a meta tag until a server sets headers.
# Vite writes the quotes as &#39;; browsers decode attributes before applying the policy.
csp=$(grep -oE '<meta http-equiv="Content-Security-Policy" content="[^"]+"' dist/index.html | sed "s/&#39;/'/g" || true)
[ -n "$csp" ] || fail "dist/index.html has no Content-Security-Policy meta tag"
for directive in "default-src 'self'" "script-src 'self'" "connect-src 'self'" "object-src 'none'"; do
    [[ "$csp" == *"$directive"* ]] || fail "CSP lacks: $directive ($csp)"
done
[[ "$csp" != *"unsafe-inline"* && "$csp" != *"unsafe-eval"* ]] || fail "CSP allows unsafe-inline or unsafe-eval: $csp"
inline=$(grep -oE '<script(>| [^>]*>)' dist/index.html | grep -v ' src=' || true)
[ -z "$inline" ] || fail "dist/index.html has an inline script, which the CSP would block: $inline"
pass "CSP meta tag present and strict: ${csp#*content=}"

# No referrer to any site, so an invitation token in the address never leaks (P1-02, C2).
grep -qE '<meta name="referrer" content="no-referrer"' dist/index.html \
    || fail "dist/index.html has no <meta name=\"referrer\" content=\"no-referrer\">"
pass "referrer policy: no-referrer"

npx vite preview --host 127.0.0.1 --port "$port" --strictPort >/tmp/prodmee-smoke-web.log 2>&1 &
preview=$!
trap 'kill "$preview" 2>/dev/null || true' EXIT

for _ in $(seq 1 30); do
    if curl -fsS -o /dev/null "$base/" 2>/dev/null; then break; fi
    sleep 1
done

page=$(curl -fsS "$base/") || fail "GET / did not answer: $(cat /tmp/prodmee-smoke-web.log)"
[[ "$page" == *'<div id="app">'* ]] || fail "GET / does not contain the app root"
pass "GET / -> 200, contains <div id=\"app\">"

asset=$(echo "$page" | grep -oE '/assets/[^"]+\.js' | head -1)
[ -n "$asset" ] || fail "no hashed script asset referenced from index.html"
code=$(curl -sS -o /dev/null -w '%{http_code}' "$base$asset")
[ "$code" = 200 ] || fail "GET $asset -> $code"
pass "GET $asset -> 200"

deep=$(curl -fsS "$base/some/deep/link") || fail "GET /some/deep/link did not answer"
[[ "$deep" == *'<div id="app">'* ]] || fail "deep link did not fall back to index.html"
pass "GET /some/deep/link -> 200 index.html (SPA fallback)"

echo "== Web smoke test passed."
