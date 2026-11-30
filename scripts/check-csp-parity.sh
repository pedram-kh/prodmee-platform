#!/usr/bin/env bash
# TD-013 (CH-007, Pedram 2026-11-30: the meta tag stays). The CSP response header (CloudFront,
# infra/terraform/staging/edge.tf) and the meta tag the build puts in index.html
# (web/vite.config.ts) must say the same thing: the same directives with the same sources, except
# that the header alone carries frame-ancestors 'none' (a meta tag cannot). The storage origin is
# the one expected origin: it must be the given one, and appear only in img-src, media-src and
# connect-src, in both.
#
#   scripts/check-csp-parity.sh "<header policy>" "<meta policy>" <storage origin>
#   scripts/check-csp-parity.sh --origin https://… <storage origin>   # fetches both from a site
#
# Exit 0 and one PASS line when they match; exit 1 and every difference otherwise.
set -euo pipefail

if [ "${1:-}" = "--origin" ]; then
  origin=$2
  storage=$3
  header=$(curl -fsSI "$origin/" | tr -d '\r' | sed -n 's/^[Cc]ontent-[Ss]ecurity-[Pp]olicy: //p')
  meta=$(curl -fsS "$origin/index.html" \
    | grep -oE '<meta http-equiv="Content-Security-Policy" content="[^"]+"' \
    | sed -e 's/^.*content="//' -e 's/"$//' -e "s/&#39;/'/g" || true)
else
  header=$1
  meta=$2
  storage=$3
fi

problems=()
[ -n "$header" ] || problems+=("no Content-Security-Policy header")
[ -n "$meta" ] || problems+=("no Content-Security-Policy meta tag")

# One line per directive: "name source source …", sources sorted, so order never matters.
normalise() {
  tr ';' '\n' <<< "$1" | sed -e 's/^ *//' -e 's/ *$//' | grep -v '^$' \
    | while read -r name sources; do
        printf '%s %s\n' "$name" "$(tr ' ' '\n' <<< "$sources" | grep -v '^$' | sort | tr '\n' ' ' | sed 's/ $//')"
      done | sort
}

header_lines=$(normalise "$header")
meta_lines=$(normalise "$meta")

grep -qx "frame-ancestors 'none'" <<< "$header_lines" || problems+=("the header lacks frame-ancestors 'none'")
! grep -q '^frame-ancestors' <<< "$meta_lines" || problems+=("the meta tag carries frame-ancestors (ignored in a meta tag)")

header_rest=$(grep -v '^frame-ancestors' <<< "$header_lines" || true)
if [ "$header_rest" != "$meta_lines" ]; then
  while IFS= read -r line; do problems+=("$line"); done < <(
    diff <(echo "$header_rest") <(echo "$meta_lines") | grep '^[<>]' \
      | sed -e 's/^< /only in the header: /' -e 's/^> /only in the meta tag: /'
  )
fi

for which in header meta; do
  lines=$([ "$which" = header ] && echo "$header_lines" || echo "$meta_lines")
  for directive in img-src media-src connect-src; do
    grep -q "^$directive .*$storage" <<< "$lines" || problems+=("the $which's $directive lacks the storage origin $storage")
  done
  outside=$(grep -v -E '^(img-src|media-src|connect-src) ' <<< "$lines" | grep -c -F "$storage" || true)
  [ "$outside" = 0 ] || problems+=("the $which names the storage origin outside img-src, media-src and connect-src")
  others=$(grep -oE 'https?://[^ ]+' <<< "$lines" | grep -v -x -F "$storage" || true)
  [ -z "$others" ] || problems+=("the $which names an origin that is not expected: $(tr '\n' ' ' <<< "$others")")
done

if [ ${#problems[@]} -gt 0 ]; then
  for problem in "${problems[@]}"; do echo "FAIL CSP parity: $problem"; done
  exit 1
fi
echo "PASS CSP header and meta tag match ($(wc -l <<< "$meta_lines" | tr -d ' ') directives; the header adds frame-ancestors 'none')"
