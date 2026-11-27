#!/usr/bin/env python3
"""Fail when a Terraform plan would create or change a resource without our three tags (Staging S-01).

Usage: terraform show -json <plan> | scripts/check-terraform-tags.py

Every resource in the plan whose type carries tags (`tags_all` in its planned values) must have
Project=prodmee, Environment=staging and ManagedBy=terraform. Resources whose type has no tags (a
route table association, a policy attachment) are listed, not failed. Also fails on any delete or
replace: those need their own "go" (R3). Prints names and types only, never attribute values.
"""
import json
import sys

REQUIRED = {"Project": "prodmee", "Environment": "staging", "ManagedBy": "terraform"}


def main() -> int:
    plan = json.load(sys.stdin)
    missing, untaggable, destructive, checked = [], [], [], 0
    for change in plan.get("resource_changes", []):
        if change.get("mode") != "managed":
            continue
        actions = change["change"]["actions"]
        address = change["address"]
        if "delete" in actions:
            destructive.append(f"{address} {'/'.join(actions)}")
        if actions in (["no-op"], ["delete"], ["read"]):
            continue
        after = change["change"].get("after") or {}
        unknown = change["change"].get("after_unknown") or {}
        if "tags_all" not in after and "tags_all" not in unknown:
            untaggable.append(f"{address} ({change['type']})")
            continue
        checked += 1
        tags = after.get("tags_all") or {}
        wrong = [k for k, v in REQUIRED.items() if tags.get(k) != v]
        if wrong:
            missing.append(f"{address}: missing or wrong {', '.join(wrong)}")

    print(f"Tagged resources checked: {checked}")
    print(f"Resource types without tags ({len(untaggable)}):")
    for line in untaggable:
        print(f"  {line}")
    if destructive:
        print("Deletes or replaces (need their own go):")
        for line in destructive:
            print(f"  {line}")
    if missing:
        print("UNTAGGED:")
        for line in missing:
            print(f"  {line}")
    ok = not missing and not destructive
    print("Tag check: PASS" if ok else "Tag check: FAIL")
    return 0 if ok else 1


if __name__ == "__main__":
    sys.exit(main())
