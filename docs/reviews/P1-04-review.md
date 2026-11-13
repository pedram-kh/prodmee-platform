# P1-04 Profiles and files — review

Status: **Cleared — walk passed** (2026-11-13; walk: `P1-04-walk.md`, W1–W8 OK at `986e5cb`; the
CI workflow change cleared by Claude) · Branch: `chunk/p1-04-profiles-files` (from `main`
`d857294`) · **Chunk branch CI: all five jobs green at `36b6e81`**: https://github.com/pedram-kh/prodmee-platform/actions/runs/43352544865 · Pushed after clearance (`chunk/p1-04-profiles-files`, then `main` by fast-forward
after a green run at that exact commit, TD-008)

Commits:

| Commit | Content |
|---|---|
| `0a66f5d` | Inventory and plan |
| `79acbca` | Rulings and the C2 prune addendum |
| `11b8e81` | S1: storage contract and the files core |
| `cfb7800` | S2: profiles API |
| `ee2d073` | S3: company logo, member cards and profiles, prune tests |
| `8b27816` | S4: web |
| `101920c` | S5: end to end |
| `986e5cb` | S6/S7: tech debt, docs, the review |
| `P1-04: walk and clearance` | The walk record; then the CI-run docs commit |

PROD-DATA RISK: NONE. No environment exists. The chunk adds six new empty tables (`user_files`,
`company_files`, `profiles`, `profile_roles`, `profile_locations`, `profile_credits`) and one
nullable column (`companies.logo_file_id`). No migration writes a row. Local runs used the throwaway
`prodmee_test`, `prodmee_smoke` and `prodmee_e2e` databases, and objects in the SeaweedFS test
bucket only.

## What shipped

- **Files core:** a new Platform domain (`api/app/Domain/Platform`).
  - **Two tables, one implementation (P1 = A):** `user_files` (U) and `company_files` (C,
    `BelongsToCompany`), sharing the `StoredFile` trait.
  - **Collections** are in `config/prodmee/files.php`: profile photo (8 MB) and company logo (2 MB).
    Both take JPEG, PNG and WebP; both cap at 40 MP and 8,000 px a side.
  - **Upload (P2 = A):** a presigned **POST policy** bound to a server-built key, the declared type
    and a size range. The browser posts straight to storage.
  - **Confirm:** the object exists, its size is within the limit, and its magic bytes match the
    declared type.
  - **Processing (P3 = A):** a worker job with GD.
    - The header limits are checked before decoding.
    - The EXIF orientation is applied.
    - 512px and 128px WebP variants are written, and the original is deleted (P5 = A).
  - **Image URLs (P6 = A):** presigned GETs with a forced `image/webp` and `inline`, valid
    15 minutes, signed from the start of a 5-minute window.
  - **Commands:**
    - `storage:cors` (P12 = A);
    - `files:prune` (C2);
    - `files:check-worker` (C3).
  - **Rate limit:** 20 upload requests per user per hour per collection (P16 = A).
- **Profiles:** in Identity.
  - `GET` and `PUT /me/profile` save the whole document (P9 = A). The limits follow P10: six link
    keys, at most 6 languages, ISO country and language lists.
  - Credits are always manual and unverified.
  - Photo upload: request, confirm, poll and remove.
  - `GET /profiles/{user}`: yours, or public; otherwise 404.
- **Tenancy:**
  - `companies.logo_file_id`, with logo upload and removal for owners and admins.
  - `GET /company` and `GET /me/companies` return logo URLs.
  - `GET /company/members` returns each member's card in a fixed number of queries.
  - `GET /company/members/{member}/profile` shows a colleague's whole profile, whatever its
    visibility, under the member-list rule. Externals are refused (C1).
- **Web:**
  - Components: `PmPopover`, `PmImageUpload`, `PmChipsInput`, and `PmAvatar` with a photo.
  - Pages: My profile (view and inline edit), profile pages for `/people/:id` and `/team/:id`, and
    company settings.
  - Shell: your photo in the user row; mini cards on the Team list; the logo beside the switcher.
  - Server field messages appear under the fields (D9).
  - The switcher says "Choose a company" (TD-025 closed).
  - Uploads use XHR with progress (`src/api/storage.ts`).
  - The CSP gains the storage origin through `VITE_STORAGE_ORIGIN` (P13 = A).
- **E2E:**
  - profile, photo, logo, mini card and the placeholder;
  - a real JPEG and PNG uploaded through the browser to SeaweedFS and processed by the worker;
  - desktop EN and phone ES;
  - against the build and the dev server.

## Decisions and how each was met

| | Decision | Met by | Evidence |
|---|---|---|---|
| D1 | Branch, nothing pushed | `chunk/p1-04-profiles-files` | `origin/main` = `d857294` |
| D2 | Profile tables, one per user, created when first needed; manual credits | four migrations; no row until saved or a photo is ready | `ProfileTest` 16, 17, 20; BR11 |
| D3 | Visibility behaviour now; signed-in only | P7 = A, P8 = A (Design) | `ProfileTest` 23, 24; `MemberProfileTest`; BR9, BR10, BR19 |
| D4 | Presigned upload, browser to storage, confirm, short-lived GETs, soft delete, no user input in keys | POST policy; confirm; `Files::remove` soft-deletes | `StorageContractTest`; `FilesTest`; BR1–BR4 |
| D5 | No nullable `company_id`; the rule for C-or-P tables | two tables; tenancy contract 8; data model §4 | `TenancyArchTest` unchanged and green; BR8 |
| D6 | Two collections, images only, no SVG; limits; thumbnails in the worker | `config/prodmee/files.php`; `ImageProcessor` | `FilesTest`; `ProfileTest` (svg, gif, pdf, over 8 MB); `CompanyFilesTest` (over 2 MB, svg) |
| D7 | Real type from the stored bytes; forced type and disposition; 404 rules; short-lived and unlogged URLs; CSP and CORS by configuration | confirm magic bytes; worker decode; `signedGet`; `storage:cors`; `VITE_STORAGE_ORIGIN` | `StorageContractTest` 5, 6; `CompanyFilesTest` 404; `csp.spec.ts`; `smoke-web.sh`; BR4, BR13, BR14 |
| D8 | My profile, profile view, photo in sidebar and Team, mini card, company settings, EN/ES | pages and components above | Vitest specs; e2e; screenshots |
| D9 | Server field messages on the new forms; TD-025 closed; TD-015 and TD-022 to P1-07 | `useFieldErrors`; switcher placeholder; `tech-debt.md` | `MyProfilePage.spec.ts`; `CompanySettingsPage.spec.ts`; `AppShell.spec.ts`; e2e |
| D10 | Tenancy suite; negative tests; confirm rejections; e2e real photo | `CompanyFilesTest`, `MemberProfileTest`, `FilesTest`, `profile.spec.ts` | below |
| D11 | Every new column in `pii-map.md` | rows for `user_files`, `company_files`, `profiles`, `profile_roles`, `companies.logo_file_id` | `PersonalDataMapTest`; BR17 |
| D12 | Out of scope stays out | no connections, feed, public pages, IMDb, documents, scanning, Sícala | `git diff d857294 --stat` |

| Ruling | Met |
|---|---|
| P1–P16 = A | As built (Design in the plan; details above). P6: test 14 proves the fixed signing start (`X-Amz-Expires=900`, the same URL within a window and a new one after it) |
| C1 | `MembersController::profile` uses `MembershipPolicy::viewAny`; externals get 403. `MemberProfileTest` "an external does not see…" ("eligible in every way but one": same company, active, external); BR19 |
| C2 | `files:prune [--dry-run] [--limit]`. Retention: pending and rejected 24 h, soft-deleted 30 days (plan addendum). Rows kept, `purged_at` set; referenced files never touched. Company files are pruned company by company (setter S3). `PruneFilesTest` 44–47; BR18; TD-026 (scheduling) |
| C3 | `smoke-image.sh` check 6 asserts `gd` (JPEG, PNG, WebP) and `exif`. Check 5b runs `files:check-worker` against the running worker container (80×40 JPEG with EXIF orientation 6 → 40×40 WebP) |
| C4 | Below ("The old platform's file keys"), and `MIGRATION-PLAN.md` §3: old keys are validated against their project's prefix before copying |
| C5 | Rulings appended to `P1-04-plan.md` |
| C6 | `tech-debt.md` TD-030, "Recorded decision (not debt)". The old repository was not touched |

## Gate board (final, verbatim)

Run on the S6/S7 tree (staged; `101920c` on the first line), Node 26. The e2e suite runs against
the production build (`npm run e2e`) and the dev server (`npm run e2e:dev`). File:
`docs/reviews/P1-04-gate-board.txt`.

```text
node v26.13.1, npm 11.20.0
$ git rev-parse --short HEAD && git status --short | grep -v '^[AM]  ' | head; true
101920c
exit=0

$ cd api && composer test
  Tests:    370 passed (1860 assertions)
  Duration: 16.77s
exit=0

$ cd api && composer analyse
 [OK] No errors                                                                 

exit=0

$ cd api && composer format:check
{"tool":"pint","result":"passed"}exit=0

$ cd api && composer audit --no-dev
No security vulnerability advisories found.
exit=0

$ cd web && npm ci
npm warn install-scripts
npm warn install-scripts Run `npm install-scripts ls` to review, or `npm install-scripts approve <pkg>` to allow.
exit=0

$ cd web && npm run typecheck
> vue-tsc --build

exit=0

$ cd web && npm run lint
> eslint . && stylelint "**/*.{css,vue}"

exit=0

$ cd web && npm run format:check
All matched files use Prettier code style!
exit=0

$ cd web && npm run test
 Test Files  32 passed (32)
      Tests  103 passed (103)
exit=0

$ cd web && npm run i18n:check
i18n:check passed: locales in /Users/pedram/Desktop/PROJECT/Gullio/prodmee-platform/web/src/i18n have identical keys and no empty values.
exit=0

$ cd web && npm audit --omit=dev
found 0 vulnerabilities
exit=0

$ scripts/check-contract.sh
Contract check passed: api/openapi and web/src/api/generated match the code.
exit=0

$ cd web && npm run e2e
  12 passed (30.3s)
exit=0

$ cd web && npm run e2e:dev
  12 passed (31.7s)
exit=0

$ scripts/smoke-web.sh
PASS  build: 50 files in dist/
PASS  CSP meta tag present and strict: "default-src 'self'; script-src 'self'; style-src 'self'; img-src 'self' data:; font-src 'self'; connect-src 'self'; base-uri 'self'; form-action 'self'; object-src 'none'"
PASS  referrer policy: no-referrer
PASS  no component gallery in the production build
PASS  no remote URL in dist/index.html or dist/assets/*.css; 13 self-hosted font files
PASS  storage origin: only in img-src and connect-src when set; absent when unset
PASS  GET / -> 200, contains <div id="app">
PASS  GET /assets/index-CLaGHK6K.js -> 200
PASS  GET /some/deep/link -> 200 index.html (SPA fallback)
exit=0

$ docker build -t prodmee-api:local api/
#25 DONE 0.0s
exit=0

$ scripts/smoke-image.sh prodmee-api:local
PASS  1. missing APP_KEY refused (exit 64): prodmee-entrypoint: refusing to start: required settings missing: APP_KEY
PASS  1c. missing WEB_URL refused (exit 64): prodmee-entrypoint: refusing to start: required settings missing: WEB_URL
PASS  1b. APP_DEBUG=true with APP_ENV=production refused (exit 64): prodmee-entrypoint: refusing to start: APP_DEBUG must be false when APP_ENV=production
PASS  2. migrate:  INFO Nothing to migrate. 
PASS  3. GET /api/v1/live -> 200 {"data":{"status":"ok"}}
PASS  3. GET /api/v1/health -> HTTP/1.1 200 OK {"data":{"status":"ok","checks":{"database":"ok","redis":"ok","storage":"ok"}}}
PASS  3. no X-Powered-By and no Server header
PASS  3. GET /api/v1/me without a token -> 401 {"error":{"code":"unauthenticated","message":"Sign in to continue."}}
PASS  4. GET /api/v1/health with Redis down -> 503 {"data":{"status":"failing","checks":{"database":"ok","redis":"failing","storage":"ok"}}}
PASS  4. no host, password or exception message in the response
PASS  4. GET /api/v1/live with Redis down -> 200
PASS  4. docker logs: [2026-11-13 01:53:26] production.WARNING: Health check failed {"check":"redis","exception":"RedisException","message":"Network is unreachable"} 
PASS  5. worker running after 5 s
PASS  5b. worker processed an image: The worker processed an image: 80×40 JPEG (EXIF orientation 6) → 40×40 WebP.
PASS  6. gd (JPEG, PNG, WebP) and exif loaded: {"gd":true,"webp":true,"jpeg":true,"png":true,"exif":true}
PASS  6. runs as uid 10001
PASS  6. no HEALTHCHECK in the image ({"Test":["NONE"]})
PASS  6. no dev packages in vendor/
PASS  6. no .env, .env.example or docker/ build folder in /app
PASS  6. no log files inside the container (LOG_CHANNEL=stderr)
exit=0

$ docker run --rm -v /Users/pedram/Desktop/PROJECT/Gullio/prodmee-platform:/repo --workdir /repo rhysd/actionlint:1.7.12 -color=false && echo actionlint-ok
actionlint-ok
exit=0

```

**e2e three times in a row** (after the board, same tree, `npm run e2e`):
- run 1: 12 passed (29.9s)
- run 2: 12 passed (30.0s)
- run 3: 12 passed (30.2s)

Retries 0, workers 1.

## Break-reverts

BR1–BR19 all failed as expected; see `P1-04-break-reverts.md` for the table and the verbatim log.

## CI

The workflow change (`.github/workflows/ci.yml`: the three `setup-php` steps now name `gd, exif`;
`actionlint` passes) was cleared by Claude on 2026-11-13.

`chunk/p1-04-profiles-files` pushed at `36b6e81` (`P1-04: walk and clearance`): https://github.com/pedram-kh/prodmee-platform/actions/runs/43352544865,
**all five jobs green**. This was the first CI run with `gd`/`exif`, the image worker check and the
upload e2e against the SeaweedFS service.
- api: 1 m 23 s
- web: 1 m 04 s
- contract: 1 m 04 s
- e2e: 2 m 27 s (12 passed in 53.6 s)
- image: 4 m 31 s

The log shows `PASS  5b. worker processed an image … → 40×40 WebP`, `PASS  6. gd (JPEG, PNG, WebP)
and exif loaded` and `PASS  storage origin: only in img-src and connect-src when set`.

`main` fast-forwards to the chunk tip after a green run at that exact commit (TD-008). The e2e build gets
`VITE_STORAGE_ORIGIN` from `playwright.config.ts` itself, so the workflow needs no new environment
variable.

## End to end and screenshots

- **12 tests:**
  - seed (2) and setup (2);
  - on desktop and phone: `company settings`, `profile`, `switch company`, and `invite, accept…`
    (which now includes the mini card).
- **What the photo test proves in a real browser:**
  - an SVG and a file over 8 MB are refused before any request;
  - a JPEG with EXIF GPS is posted straight to SeaweedFS and processed by the queue worker;
  - the image the page shows, fetched by the page itself, is `image/webp` with no EXIF;
  - a server field error (an `http` IMDb link) appears under its field, in the account's language;
  - the photo shows on the profile and in the sidebar user row (inside the drawer on phones).
- **Overlays:** the mini card is checked with `expectOverlay`: opaque, on top, clear of its
  trigger.
- **The CSP guard** fails a test on any violation, so the storage origin in the CSP is proven by
  every image load.
- **Screenshots:** 68 in `docs/reviews/P1-04-screenshots/`, `{desktop,phone}-{en,es}-NN-*.png`, 17
  per profile.
  - New ones: `14-profile-edit`, `15-profile`, `16-company-settings`, `17-member-card`.
  - Beside them, five `prototype-*.png` from the plan.

## The old platform's file keys (inventory finding, C4, C6)

- **The defect:** the old platform stores whatever S3 key the browser sends when a file is
  recorded, and never compares it with the key it presigned.
- **Where:** `content.prodmee/prodmee-slate-api/app/Http/Controllers/FileController.php:48-82`. I
  verified this excerpt and `FileResource.php:26-33` myself; the rest of the inventory came from a
  read-only agent and is cited in `P1-04-inventory.md` I1.
- **Who can exploit it:** a signed-in user who may update one project. They can register another
  project's key (or another user's chat attachment), download it through a signed URL, or delete it
  from the bucket. Through the Sícala attachment path, any bucket object can be pulled into a
  project.
- **The decision (Pedram, 2026-11-13):** not to fix it. The old platform retires at the phase 8
  cutover. It is recorded as TD-030, a recorded decision, not debt. The old repository was not
  touched.
- **The import:** `MIGRATION-PLAN.md` §3 now requires every old key to be validated against its own
  project's prefix (and to exist) before copying. A failing key is listed in the reconciliation
  report, not copied.
- **The new platform:** the server builds every key and binds the confirm step to it (BR3, BR4).

## For Pedram's walk

Setup, once (Docker running):

```bash
cd ~/Desktop/PROJECT/Gullio/prodmee-platform && git switch chunk/p1-04-profiles-files
```

```bash
docker compose up -d --wait
```

```bash
cd ~/Desktop/PROJECT/Gullio/prodmee-platform/api && composer install && php artisan migrate && php artisan storage:cors
```

`storage:cors` sets the local bucket's CORS rule to your web origin (`WEB_URL`, by default
`http://localhost:5180`). Your `api/.env` needs `AWS_ENDPOINT` set to an address your browser can
reach. `.env.example` has `http://127.0.0.1:9020`. I have not read your `.env`, so this is the one
thing to check if an upload fails.

Then three terminals. The worker is needed: photos are processed on the queue.

```bash
cd ~/Desktop/PROJECT/Gullio/prodmee-platform/api && php artisan serve --port=8010
```

```bash
cd ~/Desktop/PROJECT/Gullio/prodmee-platform/api && php artisan queue:work
```

```bash
cd ~/Desktop/PROJECT/Gullio/prodmee-platform/web && nvm use && npm ci && npm run dev
```

The walk:

| # | Step | Expect |
|---|---|---|
| W1 | Sign in; with your two companies and none chosen, look at the sidebar | The switcher reads "Choose a company"; home says to choose one (TD-025) |
| W2 | **My profile** → **Edit profile**: fill headline, roles, a location, languages, specialties, a link, a credit; **Save changes** | "Profile saved"; the view shows the subline "roles · city · languages", credits and specialties |
| W3 | Edit again; type `http://imdb.com/x` as the IMDb link; Save | The message appears under the IMDb field, in your language; nothing is saved |
| W4 | **Upload photo** with a phone photo (JPEG, a few MB) | A progress bar, then "Processing…", then your photo: in the form, on the profile, and in the sidebar user row |
| W5 | Try an SVG, and a file over 8 MB | Refused at once with a clear message |
| W6 | Choose a company you own → **Settings**: change the currency, Save; **Upload logo** | "Settings saved"; the logo shows on the page and beside the company name in the switcher |
| W7 | **Team**: click a member's name | A card on its own surface (photo or initials, role, headline) with **View profile**, which opens their profile |
| W8 | Phone width (375px): My profile in edit mode, and the Team card | One-row header; location and credit rows readable; the card above the table |

Optional:
- Spanish throughout.
- Visibility "Anyone signed in to Prodmee", then `/people/<your user id>` from another account.
- The whole suite in one command (Docker up; it has its own ports and database):

```bash
cd ~/Desktop/PROJECT/Gullio/prodmee-platform/web && npm run e2e
```

## Deviations and honest limits

1. **Uploads use a presigned POST policy, not a PUT.** That is premise 1 of the inventory, ruled
   P2 = A. Architecture §11 is updated. The POST policy's enforcement is proven on SeaweedFS only;
   the real AWS bucket is proven on staging with TD-007.
2. **Columns beyond the plan's table:**
   - `declared_type` and `declared_bytes`, so confirm checks the object against what was asked for;
   - `purged_at` (C2 addendum).
3. **The switcher's logo URLs (X10)** are signed from the key convention, without reading
   `company_files` across companies. This works because `logo_file_id` is set only when the logo is
   ready, and pruning never touches a referenced file. The `tenancy.md` X10 row is updated.
4. **Two test parsers were widened to fit new shapes.** Neither check is weaker.
   - `ValidationMessagesTest` now looks attributes up the way the validator does (`Arr::dot`), so
     nested fields such as `credits.*.year` are found. It skips `nullable`, which has no message,
     like `sometimes`.
   - `PersonalDataMapTest`'s column pattern now allows digits (`s3_key`). Before, a row with a digit
     was silently ignored.
5. **P1-02 tests updated for new response fields:**
   - `me/companies` and `company` gained `logo`; `members` gained `profile`;
   - the OpenAPI test's count of company operations went from 10 to 15.
6. **Moved under `Services` for the domain-boundary arch test:** `ProfileResource` (to
   `Identity\Services\Http`) and the upload exceptions (to `Platform\Services\Exceptions`). The test
   caught both.
7. **Found by the tests and fixed:**
   - `files:prune`'s counters leaked between two runs in one process;
   - the dev run showed a Number in a string `v-model` (the credit year is now a numeric text field);
   - the phone layout of the location and credit rows.
8. **"A member does not see Settings" is not an e2e step.** The seed has owners only. It is covered
   by `CompanySettingsPage.spec.ts` and `AppShell.spec.ts`, and the API refuses members anyway
   (`CompanyFilesTest`: 403).
9. **Plan T8 is not done.** The dev-only "mounted hook" warning on the Team page could not be
   captured: it happens while the page unloads. No fix was guessed; it is TD-031.
10. **BR5:** with the header limits removed, GD still refused the 100 MP bomb when decoding, but as
    `undecodable`. The test pins the reason, so it proves the limits run first.
11. **Revoked access lags by the URL lifetime.** A photo URL already issued stays valid until it
    expires: up to 15 minutes, by P6. Someone removed from a company could still load a photo they
    were shown in that window.
12. **The worker's memory bounds decoding.** 40 MP is about 160 MB as a GD bitmap; the production
    `memory_limit` is 256M.
13. **Country and language names** come from the browser's `Intl.DisplayNames`. An old browser may
    show a code instead of a name.
14. **Chromium only** (TD-023). The dev-server e2e run is local only; CI runs the build.
15. **Phone screenshots are full-page captures,** so the sticky header appears partway down them.
    That is how the capture renders a sticky element, not the page's layout.
16. **No crop tool** (TD-029) and **no virus scanning** (TD-028): images are re-encoded, documents
    are not uploadable yet.

## Deferred (with triggers)

| Item | Where | Trigger |
|---|---|---|
| Schedule `files:prune` | TD-026 | P1-05 |
| Bucket lifecycle rule for `incoming` | TD-027 | Staging chunk |
| Virus scanning | TD-028 | First document collection (phase 2) |
| Crop tool | TD-029 | User feedback |
| Device list, leave a company | TD-015, TD-022 | P1-07 |
| Team page dev warning | TD-031 | Next change to `MembersPage` |
| Connections visibility | data model §2 | Phase 5 |

## Deploy-log entry

None: no environment exists. The obligations recorded for the Staging chunk:
- `install-php-extensions gd exif` is already in the image;
- the bucket's CORS rule (with `POST`) and the `incoming` lifecycle rule go in Terraform (TD-007,
  TD-027);
- the web build needs `VITE_STORAGE_ORIGIN` set to the bucket's origin.

## Spot-checks performed

- **The SeaweedFS probe** (inventory I4, verbatim): presigned PUT versus POST policy.
- **The old platform's `FileController` and `FileResource`,** read myself.
- **Screenshots inspected:** profile view, member card, phone edit form (before and after the
  layout fix).
- **The image smoke** (`files:check-worker` against the worker container) and the extension check
  ran on a freshly built image.
