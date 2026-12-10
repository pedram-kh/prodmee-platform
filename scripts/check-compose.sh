#!/usr/bin/env bash
# The production compose files (PROD-COMPOSE-01; CI job `image`). Checks that:
#   - .env.example names every variable the compose files read, and holds no value but APP_ENV=production;
#   - with every variable filled by a placeholder, `docker compose config` accepts both files (all profiles);
#   - no compose file passes AUTH_FIXED_CODE, and no image is referenced by a moving tag.
set -euo pipefail

dir="$(cd "$(dirname "$0")/../deploy/compose" && pwd)"
example="$dir/.env.example"
fail() {
    echo "FAIL  $*" >&2
    exit 1
}

used=$(grep -ohE '\$\{[A-Z_]+' "$dir/data.yaml" "$dir/app.yaml" | sed 's/^\${//' | sort -u)
named=$(grep -oE '^[A-Z_]+=' "$example" | tr -d '=' | sort -u)
missing=$(comm -23 <(echo "$used") <(echo "$named"))
[ -z "$missing" ] || fail ".env.example lacks: $(tr '\n' ' ' <<<"$missing")"
echo "PASS  .env.example names all $(wc -l <<<"$used" | tr -d ' ') variables the compose files read"

values=$(grep -E '^[A-Z_]+=.+' "$example" | grep -vx 'APP_ENV=production' || true)
[ -z "$values" ] || fail ".env.example holds values: $(cut -d= -f1 <<<"$values" | tr '\n' ' ')"
echo "PASS  .env.example holds no value (APP_ENV=production only)"

! grep -q 'AUTH_FIXED_CODE' "$dir/data.yaml" "$dir/app.yaml" || fail "a compose file passes AUTH_FIXED_CODE"
images=$(grep -hoE 'image: [^ ]+' "$dir/data.yaml" "$dir/app.yaml" | sed 's/image: //')
while read -r image; do
    [[ "$image" == *@sha256:* || "$image" == *':${RELEASE_SHA'* ]] || fail "image not pinned by digest or SHA: $image"
done <<<"$images"
echo "PASS  every image pinned (base images by digest, ours by the release SHA); no AUTH_FIXED_CODE"

env_file=$(mktemp)
trap 'rm -f "$env_file"' EXIT
sed -E 's/^([A-Z_]+)=$/\1=placeholder/' "$example" \
    | sed -E 's/^RELEASE_SHA=.*/RELEASE_SHA=0000000000000000000000000000000000000000/' \
    | sed -E 's#^STORAGE_ORIGIN=.*#STORAGE_ORIGIN=https://files.example.invalid#' \
    | sed -E 's#^INTERNAL_SUBNET=.*#INTERNAL_SUBNET=10.89.0.0/24#' \
    | sed -E 's#^APP_DOMAIN=.*#APP_DOMAIN=prodmee.example.invalid#' >"$env_file"
docker compose -f "$dir/data.yaml" -f "$dir/app.yaml" --env-file "$env_file" --profile tools config -q
services=$(docker compose -f "$dir/data.yaml" -f "$dir/app.yaml" --env-file "$env_file" --profile tools config --services | sort | tr '\n' ' ')
echo "PASS  docker compose config: $services"
