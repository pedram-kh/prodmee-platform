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

# The component gallery is development-only (P1-03, D8): no gallery code in the production build.
! grep -rlq "pm-gallery-marker\|GalleryPage" dist/ || fail "dist/ contains the component gallery"
pass "no component gallery in the production build"

# Fonts are self-hosted: no remote URL in the built HTML or CSS (P1-03, D3).
! grep -lE "https?://" dist/index.html dist/assets/*.css >/dev/null 2>&1 || fail "dist/ references another origin: $(grep -lE 'https?://' dist/index.html dist/assets/*.css | tr '\n' ' ')"
# No font inlined as a data: URI either: font-src 'self' blocks those (P1-03).
! grep -l "data:font" dist/assets/*.css >/dev/null 2>&1 || fail "dist/ inlines a font as a data: URI, which the CSP blocks"
pass "no remote URL in dist/index.html or dist/assets/*.css; $(ls dist/assets/*.woff2 | wc -l | tr -d ' ') self-hosted font files"

# The storage origin (P1-04, P13 = A). Without VITE_STORAGE_ORIGIN the policy names no other origin
# (checked above). With it, the origin appears in img-src, media-src (P2-05, video) and connect-src
# and nowhere else.
storage_origin="https://files.smoke.example"
storage_out="$(mktemp -d)"
VITE_STORAGE_ORIGIN="$storage_origin" npx vite build --outDir "$storage_out" --emptyOutDir >/dev/null 2>&1 \
    || fail "build with VITE_STORAGE_ORIGIN failed"
csp_storage=$(grep -oE '<meta http-equiv="Content-Security-Policy" content="[^"]+"' "$storage_out/index.html" | sed "s/&#39;/'/g" || true)
rm -rf "$storage_out"
img_src=$(echo "$csp_storage" | grep -oE "img-src [^;\"]+")
connect_src=$(echo "$csp_storage" | grep -oE "connect-src [^;\"]+")
media_src=$(echo "$csp_storage" | grep -oE "media-src [^;\"]+")
[ "$img_src" = "img-src 'self' data: ${storage_origin}" ] || fail "with a storage origin, img-src is: $img_src"
[ "$connect_src" = "connect-src 'self' ${storage_origin}" ] || fail "with a storage origin, connect-src is: $connect_src"
[ "$media_src" = "media-src 'self' ${storage_origin}" ] || fail "with a storage origin, media-src is: $media_src"
others=$(echo "$csp_storage" | tr ';' '\n' | grep -v -E '^ ?(img-src|media-src|connect-src)' | grep -c "$storage_origin" || true)
[ "$others" = 0 ] || fail "the storage origin appears outside img-src, media-src and connect-src: $csp_storage"
[[ "$csp" != *"$storage_origin"* ]] || fail "the default build names the storage origin"
pass "storage origin: only in img-src, media-src and connect-src when set; absent when unset"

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

asset=$(grep -oE '/assets/[^"]+\.js' <<< "$page" | head -1) # TD-089: no echo into an early-exiting reader
[ -n "$asset" ] || fail "no hashed script asset referenced from index.html"
code=$(curl -sS -o /dev/null -w '%{http_code}' "$base$asset")
[ "$code" = 200 ] || fail "GET $asset -> $code"
pass "GET $asset -> 200"

deep=$(curl -fsS "$base/some/deep/link") || fail "GET /some/deep/link did not answer"
[[ "$deep" == *'<div id="app">'* ]] || fail "deep link did not fall back to index.html"
pass "GET /some/deep/link -> 200 index.html (SPA fallback)"

echo "== Web smoke test passed."
