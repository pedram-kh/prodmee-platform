# Security updates 2026-12-05 — break-reverts (R3)

Each breaks one rule in place, runs its test (it must fail), restores the file, runs it again. Output verbatim (the last lines).

### SEC BR1: every failure retried (a finding too)

Broken: `scripts/retry-audit.sh`.

```
$ scripts/retry-audit.test.sh   # broken
FAIL: finding ran 4 times; it must never be retried
(exit 1)

$ # restored
retry-audit self-test: PASS (download failures retried up to three times; a finding, a 4xx and other errors never)
```

### SEC BR2: a download failure never retried

Broken: `scripts/retry-audit.sh`.

```
$ scripts/retry-audit.test.sh   # broken
FAIL: a composer 502 twice then success did not pass
(exit 1)

$ # restored
retry-audit self-test: PASS (download failures retried up to three times; a finding, a 4xx and other errors never)
```

### SEC BR3: npm's 4xx counted as a download failure

Broken: `web/scripts/audit-check.ts` (`E5\d\d` → `E[45]\d\d`).

```
$ npx vitest run scripts/audit-check.spec.ts   # broken
     × is false for a finding, a 4xx, or a report that is not an error 2ms
⎯⎯⎯⎯⎯⎯⎯ Failed Tests 1 ⎯⎯⎯⎯⎯⎯⎯
AssertionError: expected true to be false // Object.is equality
      Tests  1 failed | 5 passed (6)
(exit 1)

$ # restored
      Tests  6 passed (6)
```
