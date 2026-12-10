#!/bin/sh
# Prodmee web: runtime settings (PROD-COMPOSE-01). Runs once at start, as the nginx user, before nginx.
#
#   STORAGE_ORIGIN        required. The files bucket's origin, e.g. https://<bucket>.s3.<region>.amazonaws.com
#   API_UPSTREAM          the API container, host:port (default api:8080)
#   TRUSTED_PROXY_RANGES  the reverse proxy's addresses (comma-separated CIDRs; Traefik's network). Only
#                         these may say who the client is (X-Forwarded-For). Empty: nobody.
#   RESOLVER              the DNS server for API_UPSTREAM (default: the container's own, Docker's 127.0.0.11)
#
# Refuses to start (exit 64) on a missing or malformed value; prints names, never secrets (there are none).
set -eu

out=/var/cache/nginx/prodmee
mkdir -p "$out"

refuse() {
    echo "prodmee-web: refusing to start: $1" >&2
    exit 64
}

storage="${STORAGE_ORIGIN:-}"
[ -n "$storage" ] || refuse "STORAGE_ORIGIN is not set"
# An origin only: scheme, host, optional port. Nothing that could break out of a header or an attribute.
printf '%s' "$storage" | grep -Eq '^https?://[A-Za-z0-9.-]+(:[0-9]{1,5})?$' \
    || refuse "STORAGE_ORIGIN must be an origin such as https://host (no path, no quotes)"

upstream="${API_UPSTREAM:-api:8080}"
printf '%s' "$upstream" | grep -Eq '^[A-Za-z0-9.-]+:[0-9]{1,5}$' || refuse "API_UPSTREAM must be host:port"

resolver="${RESOLVER:-${NGINX_LOCAL_RESOLVERS:-127.0.0.11}}"
printf '%s' "$resolver" | grep -Eq '^[][0-9A-Fa-f.: ]+$' || refuse "RESOLVER must be one or more addresses"

# index.html with the storage origin in its CSP meta tag.
sed "s#https://storage-origin.invalid#${storage}#g" /usr/share/nginx/index.html.template > "$out/index.html"
grep -q 'storage-origin.invalid' "$out/index.html" && refuse "index.html still names the placeholder"

# The CSP header: the meta tag's policy plus frame-ancestors 'none' (a meta tag cannot carry it), so
# header and page say the same thing by construction (scripts/check-csp-parity.sh proves it).
meta=$(grep -oE '<meta http-equiv="Content-Security-Policy" content="[^"]+"' "$out/index.html" \
    | sed -e 's/^.*content="//' -e 's/"$//' -e "s/&#39;/'/g")
[ -n "$meta" ] || refuse "index.html has no Content-Security-Policy meta tag"
printf 'map "" $prodmee_csp { default "%s; frame-ancestors '"'"'none'"'"'"; }\n' "$meta" > "$out/http.conf"

{
    echo "resolver ${resolver} valid=10s ipv6=off;"
    echo "set \$prodmee_api http://${upstream};"
    ranges="${TRUSTED_PROXY_RANGES:-}"
    if [ -n "$ranges" ]; then
        echo "real_ip_header X-Forwarded-For;"
        echo "real_ip_recursive on;"
        for range in $(printf '%s' "$ranges" | tr ',' ' '); do
            printf '%s' "$range" | grep -Eq '^[0-9A-Fa-f.:]+(/[0-9]{1,3})?$' \
                || refuse "TRUSTED_PROXY_RANGES holds something that is not an address range"
            echo "set_real_ip_from ${range};"
        done
    fi
} > "$out/server.conf"

echo "prodmee-web: storage origin, API upstream and $( [ -n "${TRUSTED_PROXY_RANGES:-}" ] && echo "trusted proxy ranges" || echo "no trusted proxy" ) set"
