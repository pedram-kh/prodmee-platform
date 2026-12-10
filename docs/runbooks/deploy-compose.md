# Production on one server (Docker Compose)

Status: v1 · 2026-12-10 (PROD-COMPOSE-01) · The production path in use (ruling C1). The AWS path
(`deploy-cutover.md`, `infra/terraform/production`) is kept as the alternative, not in use.
Written for public readers: no account value, address or name of anyone here. Report results and counts.

You run everything here; nobody else touches the server. Every deploy is by hand (C7).

## 0. Shorthand

On the server, in `/srv/prodmee` (the compose files and `.env`, nothing else):

```bash
alias pc='docker compose -f data.yaml -f app.yaml'   # every command below starts with pc
```

## 1. Prepare (once)

| What | How |
|---|---|
| Server | Docker Engine with Compose v2; your Traefik on it with HTTPS; `aws` CLI and `gpg` for the restore test |
| Files | Copy `deploy/compose/data.yaml`, `app.yaml`, `.env.example` of the release to `/srv/prodmee` |
| Settings | `cp .env.example .env && chmod 600 .env`, fill every value (its comments say how) |
| Files bucket | A private S3 bucket; an IAM user with `iam-files-key.json` (replace `FILES_BUCKET`; drop the `OLD_BUCKET` statements until the cutover); its key in `.env` |
| Backup bucket | Another private bucket, versioning on, `aws s3api put-bucket-lifecycle-configuration --bucket <backup bucket> --lifecycle-configuration file://s3-lifecycle-backups.json` (14 days); an IAM user with `iam-backup-key.json` (put only); its key in `.env` |
| Mail | Postmark: the sending domain verified (DKIM, Return-Path); the server token in `.env` |
| Traefik | `TRAEFIK_NETWORK`, `TRAEFIK_ENTRYPOINT`, `TRAEFIK_CERT_RESOLVER`, and `TRAEFIK_PROXY_RANGES` = the Subnet of `docker network inspect <network>` |
| Pull access | The images are public on ghcr.io; no login needed |
| Backups | `crontab -e`: `15 3 * * * cd /srv/prodmee && docker compose -f data.yaml -f app.yaml run --rm backup-dump && docker compose -f data.yaml -f app.yaml run --rm backup-upload >> /var/log/prodmee-backup.log 2>&1` |

## 2. First deploy

Set `RELEASE_SHA` in `.env` to the full SHA the platform owner names (images `ghcr.io/pedram-kh/prodmee-platform-api|web:<sha>`).

```bash
pc pull                                              # both images of the release, the data images
pc up -d --wait postgres valkey                      # the database and Valkey, healthy
pc run --rm migrate                                  # the structure (as the owner); must exit 0
pc run --rm tools db:app-user                        # the app's own database user (TD-100): DML only
pc run --rm tools sicala:prices                      # Sícala's model prices
pc run --rm tools app:check-key                      # APP_KEY encrypts, decrypts and signs
pc run --rm tools storage:cors                       # the files bucket accepts uploads from the address
pc run --rm tools feature:set mail.outbound on       # real mail
pc run --rm tools feature:set signup.open off        # no self sign-up
pc run --rm tools feature:set content.enabled off    # the content marketplace stays closed
pc up -d --wait                                      # web, api, worker, scheduler, healthy
```

Then the smoke checks (§4) and an admin: `pc run --rm tools user:create --email=<email> --name=<name> --platform-admin`.

## 3. Later deploys

```bash
sed -i 's/^RELEASE_SHA=.*/RELEASE_SHA=<new sha>/' .env   # the release the platform owner names
pc pull api web                                      # the new images
pc run --rm migrate                                  # structure changes, if any (exit 0 or stop here)
pc run --rm tools db:app-user                        # grants on new tables
pc up -d --wait                                      # replaces the containers (a few seconds down)
```

Then §4. Write down the previous SHA first: it is the rollback (§9).

## 4. Smoke checks (after every deploy)

```bash
O=https://<domain>; S=<STORAGE_ORIGIN>
curl -fsS "$O/api/v1/live" >/dev/null && echo "PASS live"
curl -fsS "$O/api/v1/health" | jq -e '.data.status == "ok"' && echo "PASS health"
curl -fsS "$O/api/v1/auth/options" | jq -e '.data.fixedCode == false' && echo "PASS no fixed code"
curl -fsSI "$O/" | grep -i "^content-security-policy:.*frame-ancestors 'none'" && echo "PASS CSP"
curl -fsSI "$O/" | grep -i '^strict-transport-security:' && echo "PASS HSTS"
curl -fsSI "$O/" | grep -i '^x-robots-tag: noindex, nofollow' && echo "PASS noindex"
curl -fsS "$O/robots.txt" | grep -qx 'Disallow: /' && echo "PASS robots"
pc run --rm tools files:check-worker && echo "PASS worker processes an image"
pc run --rm tools scheduler:heartbeat --show=5        # wait 2 minutes after the start: runs every minute
pc ps                                                # every service "healthy" (scheduler: "Up")
```

From a clone of the repository, also: `scripts/check-csp-parity.sh --origin "$O" "$S"`.

## 5. Backup and the restore test (before go-live, then every three months)

The nightly job (§1) dumps the database, encrypts it with `BACKUP_PASSPHRASE` (gpg, AES-256), uploads
it to `s3://<backup bucket>/prodmee/` and deletes the local copies; the bucket deletes it after 14 days.
Keep the passphrase outside the server too: without it no backup opens.

```bash
pc run --rm backup-dump && pc run --rm backup-upload   # one backup now; "uploaded prodmee-<time>.dump.gpg"
aws s3 ls s3://<backup bucket>/prodmee/              # with your own credentials (the backup key cannot read)
F=prodmee-<time>.dump.gpg
pc run --rm --entrypoint sh -e AWS_ACCESS_KEY_ID=<a reader's key> -e AWS_SECRET_ACCESS_KEY=<its secret> backup-upload \
  -c "aws s3 cp s3://\$BACKUP_BUCKET/prodmee/$F /backups/ && printf %s \"\$BACKUP_PASSPHRASE\" | gpg --batch --passphrase-fd 0 -o /backups/restore.dump -d /backups/$F"
pc run --rm --entrypoint sh backup-dump -c 'createdb -h postgres -U prodmee prodmee_restore_test && pg_restore -h postgres -U prodmee -d prodmee_restore_test --exit-on-error /backups/restore.dump'
pc run --rm -e DB_DATABASE=prodmee_restore_test tools db:counts > restored.txt   # the copy's row counts
pc run --rm tools db:counts > live.txt && diff live.txt restored.txt && echo "PASS restore"  # equal (on a quiet moment)
pc run --rm --entrypoint dropdb backup-dump -h postgres -U prodmee prodmee_restore_test   # remove the copy
pc run --rm --entrypoint sh backup-dump -c 'rm -f /backups/*.gpg /backups/restore.dump'   # and the files
```

A real restore (the database is lost): stop the app (`pc stop web api worker scheduler`), restore into
`prodmee` instead of the test copy (`dropdb` and `createdb prodmee` first), `pc run --rm tools db:app-user`,
`pc up -d`, §4.

## 6. The export

The old platform's export is a folder of JSON files. Put it on the server outside any repository, e.g.
`/srv/prodmee-import/export` (`chmod -R go-rwx`), and make a manifest folder owned by the app's user:
`mkdir /srv/prodmee-import/manifest && chown 10001:10001 /srv/prodmee-import/manifest`. Set `EXPORT_DIR`
and `MANIFEST_DIR` in `.env`. Never copy either anywhere else; report counts only.

## 7. Rehearsal (before the cutover; repeat until clean)

For the file copy, add the `OLD_BUCKET` statements of `iam-files-key.json` to the files key (and the KMS one
if the old bucket uses a KMS key).

```bash
pc run --rm import legacy:import --source=/export --dry-run              # everything checked, nothing written
pc run --rm import legacy:import --source=/export --manifest=/manifest/files-manifest.json   # the import
pc run --rm import legacy:import --source=/export --manifest=/manifest/files-manifest.json   # re-run: all "Skipped", Failed 0
pc run --rm tools db:counts                                              # equal after the import and the re-run
pc run --rm import legacy:files-copy --manifest=/manifest/files-manifest.json --old-bucket=<old bucket> [--old-region=<region>] --dry-run
pc run --rm import legacy:files-copy --manifest=/manifest/files-manifest.json --old-bucket=<old bucket> [--old-region=<region>]
```

Each must end with `Failed: 0` (the copy: every file copied or reported). Report the tables' counts and
the coproduction/proprietary line. Then look at the platform with the platform owner.

**Clean start (before go-live only; never once real people use it).** Back to empty for the next
rehearsal or the cutover. After go-live the import refuses a used database by itself.

```bash
pc stop web api worker scheduler                     # nothing writes
pc rm -f -s postgres valkey                          # the data containers
docker volume rm prodmee-production_postgres-data prodmee-production_valkey-data   # the database and the queues: gone
aws s3 rm s3://<files bucket> --recursive            # every file (your own credentials)
pc up -d --wait postgres valkey && pc run --rm migrate && pc run --rm tools db:app-user   # empty, structure only
```

Then §2 from `sicala:prices` on.

## 8. Cutover

1. Old platform read-only (its own procedure); a final export into `EXPORT_DIR` (§6).
2. Clean start (§7), then the import, re-run and file copy (§7, without `--dry-run`); `Failed: 0` each.
3. Remove the `OLD_BUCKET` and KMS statements from the files key's policy (the old bucket is read only during the window).
4. DNS: point the domain at the server (its A/AAAA record; TTL 300 a day before). Traefik gets the
   certificate for `APP_DOMAIN` on the first HTTPS request.
5. §4 on `https://<domain>`; sign in as one imported person with an emailed code.
6. Tell the platform owner: done, counts, the time.

## 9. Rollback

- **A deploy went wrong:** `RELEASE_SHA=<previous sha>` in `.env`, `pc up -d --wait`, §4. A migration
  that ran is not undone by this; if the old release cannot run on it, restore the backup taken before
  the deploy (§5, a real restore).
- **The cutover went wrong (before people use the new platform):** DNS back to the old platform, which
  was only read-only: make it writable again. Nothing on the old side was changed.

## 10. What to report (to the platform owner; public-safe)

After each deploy or rehearsal: the date, the SHA, each command's exit code, the PASS lines of §4, the
import's table counts and `Failed`, the restore test's PASS. Never a key, an address, a bucket name or
anyone's name or email.
