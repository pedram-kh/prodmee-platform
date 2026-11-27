#!/usr/bin/env bash
# Self-test of scripts/check-terraform-tags.py (Staging S-01): a tagged plan passes; a plan with a
# resource missing a tag, or with a delete, fails. Run by the CI `terraform` job.
set -euo pipefail
here="$(cd "$(dirname "$0")" && pwd)"
check="$here/check-terraform-tags.py"
tags='{"Project":"prodmee","Environment":"staging","ManagedBy":"terraform"}'

plan() { printf '{"resource_changes":[%s]}' "$1"; }
res() { printf '{"mode":"managed","address":"%s","type":"aws_x","change":{"actions":%s,"after":%s,"after_unknown":{}}}' "$1" "$2" "$3"; }

ok=$(plan "$(res a.tagged '["create"]' "{\"tags_all\":$tags}"),$(res b.notags '["create"]' '{}')")
untagged=$(plan "$(res a.tagged '["create"]' '{"tags_all":{"Project":"prodmee","Environment":"staging"}}')")
deleting=$(plan "$(res a.gone '["delete"]' 'null')")
replacing=$(plan "$(res a.swap '["delete","create"]' "{\"tags_all\":$tags}")")

echo "$ok" | python3 "$check" > /dev/null || { echo "FAIL: a fully tagged plan was refused"; exit 1; }
for name in untagged deleting replacing; do
    if echo "${!name}" | python3 "$check" > /dev/null; then
        echo "FAIL: the $name plan passed"; exit 1
    fi
done
echo "check-terraform-tags self-test: PASS (tagged passes; untagged, delete and replace fail)"
