#!/usr/bin/env bash
# The image content check (PROD-COMPOSE-01, C2; the publish-images workflow runs it before every push).
# The images and the repository are public: an image must hold no env file, no key, no secret value and
# nothing of the old platform's export.
#
#   scripts/check-image-content.sh <image>                       # names, patterns, the image's settings
#   scripts/check-image-content.sh <image> --export <folder>     # also: no email, name or project title
#                                                                # of the export (local only; counts only)
#
# Exit 0 and one PASS line per check; exit 1 and the paths (never the values) otherwise.
set -euo pipefail

image=${1:?usage: check-image-content.sh <image> [--export <folder>]}
export_dir=""
[ "${2:-}" = "--export" ] && export_dir=${3:?--export needs a folder}

work=$(mktemp -d)
container=$(docker create "$image" true)
trap 'docker rm -f "$container" >/dev/null 2>&1 || true; rm -rf "$work"' EXIT
docker export "$container" | tar -x -C "$work" 2>/dev/null || true
problems=0
bad() {
    echo "FAIL  $*"
    problems=$((problems + 1))
}

# 1. Files that must never be in an image. CA certificates (public) are the one kind of .pem allowed.
names=$(cd "$work" && find . -type f \( -name '.env' -o -name '.env.*' -o -name '*.key' -o -name 'id_rsa*' \
    -o -name 'id_ed25519*' -o -name '*.p12' -o -name '*.pfx' -o -name '*.pem' -o -name 'credentials' \
    -o -name '*.tfstate' -o -name '*.tfvars' -o -path '*prodmee_slate*' \
    -o -regex '.*/\(users\|projects\|buyers\|pitches\|invitations\|showcases\|project_files\)_[0-9]\{12\}\.json' \) \
    | grep -vE '^\./(etc/ssl|usr/share/ca-certificates|usr/lib/ssl|usr/local/share/ca-certificates|etc/pki|usr/share/pki)/' \
    | grep -vE '/vendor/composer/ca-bundle/res/cacert\.pem$|/vendor/guzzlehttp/guzzle/.*\.pem$|/certifi/cacert\.pem$' || true)
if [ -n "$names" ]; then bad "forbidden files: $(tr '\n' ' ' <<<"$names")"; else echo "PASS  no env file, key file, Terraform state or export file"; fi

# 2. Secret-shaped content anywhere in the file system.
patterns='-----BEGIN ([A-Z]+ )?PRIVATE KEY-----|AKIA[0-9A-Z]{16}|sk-ant-api[0-9]{2}-[A-Za-z0-9_-]{20,}|github_pat_[A-Za-z0-9_]{30,}|gh[pousr]_[A-Za-z0-9]{36}|base64:[A-Za-z0-9+/]{43}='
hits=$(grep -rlIE "$patterns" "$work" 2>/dev/null | sed "s#^$work##" || true)
if [ -n "$hits" ]; then bad "secret-shaped content in: $(tr '\n' ' ' <<<"$hits")"; else echo "PASS  no private key, AWS key id, Anthropic or GitHub token, APP_KEY"; fi

# 3. The image's own settings: only names this platform defines as safe defaults, none a secret.
envs=$(docker image inspect -f '{{range .Config.Env}}{{println .}}{{end}}' "$image" | grep -v '^$' | cut -d= -f1)
unexpected=$(grep -vxE 'PATH|HOME|LANG|LC_ALL|TZ|NGINX_VERSION|NJS_VERSION|NJS_RELEASE|PKG_RELEASE|DYNPKG_RELEASE|PHPIZE_DEPS|PHP_[A-Z0-9_]+|GPG_KEYS|XDG_[A-Z_]+|FRANKENPHP_[A-Z_]+|GODEBUG|APP_ENV|APP_DEBUG|LOG_CHANNEL|LOG_LEVEL' <<<"$envs" || true)
if [ -n "$unexpected" ]; then bad "unexpected settings baked into the image: $(tr '\n' ' ' <<<"$unexpected")"; else echo "PASS  image settings: $(wc -l <<<"$envs" | tr -d ' ') names, all defaults, no secret"; fi

# 4. Locally only: nothing of the export (emails, people's names, project titles), counted, never shown.
if [ -n "$export_dir" ]; then
    found=$(python3 -I - "$export_dir" "$work" <<'PY'
import glob, json, os, sys
d, root = sys.argv[1], sys.argv[2]
def rows(name):
    files = glob.glob(os.path.join(d, name + "_*.json"))
    return list(json.load(open(files[0])).values())[0] if files else []
needles = set()
for u in rows("users"):
    if u.get("email"): needles.add(u["email"].lower())
    if len((u.get("name") or "").split()) >= 2: needles.add(u["name"].lower())
for i in rows("invitations"):
    if i.get("email"): needles.add(i["email"].lower())
for b in rows("buyers"):
    if len((b.get("contact") or "").split()) >= 2: needles.add(b["contact"].lower())
for p in rows("projects"):
    t = (p.get("title") or "").strip()
    if len(t.split()) >= 2 and len(t) >= 8: needles.add(t.lower())  # one-word titles are ordinary words
hits = 0
for base, _, files in os.walk(root):
    for f in files:
        path = os.path.join(base, f)
        try:
            if os.path.getsize(path) > 50_000_000: continue
            text = open(path, "rb").read().decode("utf-8", "ignore").lower()
        except OSError:
            continue
        hits += sum(1 for n in needles if n in text)
print(f"{len(needles)} {hits}")
PY
)
    read -r checked count <<<"$found"
    if [ "$count" != 0 ]; then bad "$count matches of the export's people or titles (of $checked checked)"; else echo "PASS  none of the export's $checked emails, names or titles"; fi
fi

[ "$problems" = 0 ] || exit 1
echo "== $image: content check passed."
