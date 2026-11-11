# Deploy log

The one record of what runs where. Newest first. An entry is opened as PENDING by the docs commit of
the change that creates the obligation; later batches stack onto it until it is deployed.

## Template

```
### <env> — <date> — PENDING | DEPLOYED
1. Status: PENDING | DEPLOYED | ABORTED
2. Range: <from SHA (exclusive)> → <to SHA>
3. Changes carried: <chunk / CH ids>
4. Migrations: <names, or none>
5. Pre-deploy reads: <query → number returned, or not read>
6. Snapshot: <ID, date verified, available yes/no>
7. Infra: <worker restart, scheduler, env changes, new services>
8. Commands: <name — dry-run counts — real counts — idempotence check>
9. Post-deploy verification: <checks and results>
10. Flags changed: <flag, from → to, read-back>
11. Operator: <name>
12. Anything unexpected: <write "none observed" only if checked; silence is not valid>
```

Fields nobody checked are written `not read`.

---

(no deploys yet)
