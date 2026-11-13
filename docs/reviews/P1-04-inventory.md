# P1-04 Profiles and files — inventory

Status: Read-only inventory · 2026-11-13 · Author: Claude Code · Branch `chunk/p1-04-profiles-files`
from `main` `d857294` (= `origin/main`)

PROD-DATA RISK: NONE — read-only. The only writes were scratch objects under `probe/` in the local
SeaweedFS **test** bucket (`prodmee-test`, throwaway credentials from `web/e2e/env.ts`), deleted by
the probe itself.

Sources:
- **Old platform** (`~/Desktop/PROJECT/Gullio/content.prodmee`, read-only, no `.env` opened).
  Paths below are relative to it: `API/` = `prodmee-slate-api/`, `WEB/` = `prodmee-slate-web/`.
- **The prototype** `docs/reference/prodmee-slate-content-crew-ep_vJul23l.html`:
  - plain numbers are file lines;
  - `EP:n` is line n inside the Executive Producer app string on file line 5079, after unescaping;
  - "Crew" is the minified bundle on file line 5429.
- **This repository** at `d857294`.

## I1 — The old platform's file code

**The most serious finding: the browser chooses the S3 key, and nothing checks it.**
- `FileController@store` saves whatever `key` the request sends (`API/app/Http/Controllers/FileController.php:48-82`,
  `'key' => ['required', 'string', 'max:1024']` at `:54`, written at `:73`). It never compares the
  key with the one it presigned.
- A signed URL is then issued for that key (`API/app/Http/Resources/FileResource.php:26-33`).
- **Effect:** anyone who can update one project can register another project's key and download it,
  or delete it (`destroy`, `:84-96`, deletes the row's `s3_key` from S3).
- The Sícala attachment path reads any key the request names and sends the bytes to the model
  (`API/app/Http/Controllers/AiController.php:33`, `:112`; `API/app/Services/Sicala.php:291`).

This is a live defect on the old platform, outside this chunk; reported separately to Pedram. I
verified the two controller excerpts myself.

| Area | Old platform (path:line) | Keep / change |
|---|---|---|
| Presign | `FileController.php:22-43` and `AiController.php:71-92`: `temporaryUploadUrl` (a presigned **PUT**), 10 minutes, `ContentType` from the client; no size limit; key `projects/{id}/{slot}/{slug(filename)}-{rand}.{raw extension}` (`:31-33`); the content type is any string (`:27`) | **Change:** no size or type limit; user input (slug and raw extension) in the key |
| Record | `FileController@store` `:48-82`: `key`, `mime_type` and `size` from the request body, written as-is into `project_files` (`API/database/migrations/2026_06_14_200000_create_slate_schema.php:97-107`); no HeadObject, no sniffing | **Change:** trusts the browser for key, type and size |
| Download | `FileResource.php:26-33`: `temporaryUrl(…, 30 min)`, embedded in every project payload (`ProjectResource.php:45`); no `ResponseContentType` or `ResponseContentDisposition`; opened with `<a target="_blank">` (`WEB/src/components/ProjectFiles.vue:57`) | **Change:** served inline with the uploader's content type; add forced type and disposition |
| Public links | Share `ShareController.php:24` and showcase `ShowcaseController.php:135-145, 217-235`: 1-hour URLs by token | Later phases (X6) |
| Delete | `FileController.php:84-96`: hard delete of row and object; project delete orphans objects (`ProjectController.php:77-83`); no lifecycle rule (`API/infra/storage.tf`) | **Change:** soft delete; server-owned keys only |
| Images | None. I searched for Intervention, Imagick, `imagecreate`, `getimagesize`, `exif` and `thumbnail` and found nothing. Originals, EXIF included, are served | **Change:** re-encode |
| Photos and logos | None: `WEB/src/components/Avatar.vue:1-10` renders initials only | New |
| Storage | Disk `API/config/filesystems.php:50-61`, `throw => false`; private bucket with all public-access blocks (`API/infra/storage.tf:2-12`); CORS `storage.tf:15-24` (web domain only, `GET`/`PUT`/`HEAD`, headers `*`) | **Keep** the private bucket and origin-only CORS; **change** headers `*` |
| Browser upload | `WEB/src/stores/slate.js:170-192`: `fetch` PUT, then a metadata POST with `file.type` and `file.size`; no progress (`fetch` cannot report upload progress) | **Change:** XHR for progress |
| Rules per slot | Slot names only (`FileController.php:16`); type hints only as client `accept` attributes (`ProjectFiles.vue:16-20`); no size limits anywhere | **Change:** one server-side rule set per collection |
| Tests | `API/tests/Feature/ApiFlowTest.php:118-148` posts an arbitrary key without presigning, and passes | **Change:** test key binding, limits, confirmation |

**What to keep:**
- the two-step flow: presign, then the browser uploads, then the API records;
- a private bucket;
- origin-restricted CORS.

Everything else is replaced.

## I2 — The prototype's profile

### Screens

The rendered screens are in `docs/reviews/P1-04-screenshots/prototype-*.png`.

| Screen | Lines | Shows / edits |
|---|---|---|
| Sidebar user row (Slate) | 1548-1555 | Initials avatar, name, `role · type`; opens My profile (nav item 1526) |
| My profile, view (Slate and Content share it) | 5594-5659 | Photo or initials (5620), name, a derived subline "roles · cities · languages" (5619), availability pill (5638), link chips (5616), stats (5607, 5612), "Selected credits" with ✓ Verified (5643-5651), "Specialties" chips (5653-5657) |
| My profile, edit (inline) | 5660-5741 (draft 5528-5543, save 5577-5593) | Photo upload or remove (5680-5685), full name (5686), locations as country + city, up to 3 (5688-5695), roles up to 5 with the first primary (5696-5703, hint 5703), languages up to 6 (5704-5710), availability (5712), specialties comma-separated (5713), IMDb, Instagram, LinkedIn and Facebook URLs (5719-5722), "Auto-fill credits from IMDb" (5724, 5743-5801), credits as title / role / year rows (5727-5738) |
| Mini profile card | 5804-5868 (triggers 5338, 5358, 5380) | Photo or initials (5834), name with "· 1st" (5843), roles (5844), meta "cities · languages · credits" (5830-5833), availability (5847), links (5825-5828), Connect / Follow / Message buttons (5854-5868) |
| Team directory | 1716-1735 | Cards: initials, name, role, project count; opens a person modal (2063-2100) that edits membership, not the profile |
| Avatars elsewhere | 1395-1398 (`avatar()`) | Initials only: the prototype never shows a photo in lists |
| Settings → Companies | 4218-4263 | Logo preview with a two-letter fallback (4225), Upload / Replace / Remove logo (`accept="image/*"`, 4231-4233), rename (4227). The logo replaces the Prodmee wordmark in the sidebar (1536) and on share pages (2244-2254). Platform-admin only (1638) |
| EP and Crew profiles | EP:4711-4800; Crew | The same fields, plus a department per role, company, phone or WhatsApp, "Gear & specialties", and computed stats (recommendations, response rate) |

### Photo handling

- Slate and Content store the raw file as a data URL, with no resize, crop or type hint
  (5562-5568, 5683).
- EP and Crew downscale to 400px wide and save as JPEG at 0.85 (EP:4539-4549).
- There is no visibility control anywhere. "Connections" exists only as the social graph
  (5870-5926: the 1st badge, Connect buttons and the DM unlock), and never limits which fields are
  shown.

### Fields compared with `03-DATA-MODEL.md` §2

| Field | Prototype | Data model | Note |
|---|---|---|---|
| Display name | 5686 | `display_name` | — |
| Photo | 5683 | `photo_file_id` | — |
| Roles ≤ 5, the first primary | 5696-5703 | `profile_roles` (label, position) | Crew/EP add a department (→ `crew_profiles`, phase 7) |
| Locations ≤ 3, country + city | 5688-5695 | `profile_locations` | EP picks from a country→city list (EP:4741) |
| Languages ≤ 6 | 5704-5710 | `languages text[]` (no limit) | **Limit missing** from the model |
| Specialties | 5713 | `skills text[]` | Comma-separated in the prototype |
| Availability | 5712 | `availability_note` | — |
| Links | 5719-5722: imdb, instagram, linkedin, **facebook** | imdb, linkedin, **website**, instagram, **vimeo** | **facebook missing** from the model; website and vimeo are not in the prototype |
| Credits | 5727-5738 (title, "Role · Format", year, ✓ verified) | `profile_credits` (title, role, year?, source, verified, position) | The prototype's sources also include `imdb-web` (unverified) and `prodmee` (EP:5550) |
| Headline | not present (a derived subline) | `headline?` | Model only |
| Bio | not editable anywhere (canned "About", EP:5573-5578) | `bio?` | Model only |
| Visibility | not present | `visibility` | Model only |
| Company, phone, department, stats | EP/Crew only | not in `profiles` | Belong to membership or `crew_profiles`, or are computed |

## I3 — The "C or P" tables

Every table in `03-DATA-MODEL.md` with an optional `company_id`:

| Table | Line | Phase | What the null means | Options that keep the invariant |
|---|---|---|---|---|
| `files` | 69 | **1 (now)** | A file owned by a person or the platform (profile photo, story documents, crew reels) | (a) **Two tables: `company_files` (C, `BelongsToCompany`) and `user_files` (U, `user_id` not null)**, sharing one implementation. (b) One table without `company_id`, guarded by policy only: drops the tenancy scope for company files (rejected by D5). (c) A "platform company" sentinel row: fake data in every query, and a leak path (rejected) |
| `activity_log` | 71 | 1 (P1-05) | An action outside any company (sign-in, profile change) | Split: `company_activity` (C) and `account_activity` (U) |
| `usage_events` | 72 | 1 (P1-06) | AI use by a writer or crew member outside a company | Split: `company_usage_events` (C) and `user_usage_events` (U) |
| `notifications` | 70 | 1 (P1-05) | A notification not about a company | Owned by the user (U) only. A company it concerns goes in `data` or a named reference column, never `company_id` |
| `ai_conversations` | 81 | 1 (P1-06) | A writer or crew conversation | Split by door: company door conversations C, personal U |
| `checklist_templates` | 92 | 2 | The platform's default template | `checklist_templates` (P, platform defaults) and the company's own copy (C) |

The existing precedent for a reference that is not ownership is `posts.as_company_id` (line 157).
The arch test (`api/tests/Feature/Tenancy/TenancyArchTest.php:75-118`) binds the column name
`company_id` only: not null, leading an index, and the model uses `BelongsToCompany` if and only if
it has the column. A two-table design passes it unchanged.

## I4 — Presigned upload against SeaweedFS and S3

### What this repository has

| Item | Where |
|---|---|
| S3 disk | `api/config/filesystems.php:41-50`, with `'throw' => false` at `:50` |
| Presign round trip and bucket CORS contract tests | `api/tests/Feature/StorageContractTest.php:88-135`. The rule is web origin only, `PUT`/`GET`, header `content-type` (`:45-58`) |
| Health check | `headBucket` (`api/app/Support/Health/StorageCheck.php:20-40`) |
| SeaweedFS | `chrislusf/seaweedfs:4.53` on 127.0.0.1:9020, buckets `prodmee-local` and `prodmee-test` (`docker-compose.yml:39-54`) |
| CI services | The same in the `api`, `image` and `e2e` jobs (`.github/workflows/ci.yml:59-60, 253-254, 333-334`) |
| Local settings | `api/.env.example:57-62` sets `AWS_ENDPOINT=http://127.0.0.1:9020`, which the host's browser can reach |
| Real-bucket CORS | Still TD-007 (Staging chunk) |

### Probe (verbatim, scratch script against the local test bucket)

```text
signed headers: host
1a exact type+len: [200,""]
1b wrong type: [200,""]
1c longer body: [200,""]
2 post policy small: 204 
2 post policy big: 400 <?xml version="1.0" encoding="UTF-8"?> <Error><Code>EntityTooLarge</Code><Message>Your proposed upload exceeds the maximum allowed object size.</Message><Resour
3 head probe/1: len=5000 type=image/png
4 get overrides: ["Content-Disposition: attachment","Content-Type: application\/octet-stream"]
cleaned
---
ok: 204 
wrong content-type field: 403 AccessDenied
wrong key field: 403 AccessDenied
tampered policy: 403 SignatureDoesNotMatch
exists probe/3 type=image/png
absent other/evil
```

What the probe shows:
1. **A presigned PUT from the AWS SDK signs only `host`.** `ContentType` and `ContentLength`
   passed to `PutObject` are not signed headers. A wrong content type (1b) and a body 50× the
   declared length (1c) were both accepted (`200`). The object keeps the type the browser sent.
   - Architecture §11's "presigned PUT" therefore cannot limit size or type at upload time.
   - Laravel's `temporaryUploadUrl` (used by the contract test and the old platform) is this same
     call.
2. **A presigned POST policy is enforced by SeaweedFS:**
   - `content-length-range` (`400 EntityTooLarge`);
   - an `eq` on `$key` and on `$Content-Type` (`403 AccessDenied`);
   - a tampered policy (`403 SignatureDoesNotMatch`).

   AWS S3 documents the same conditions for POST policies. They will be proven on the real bucket
   on staging, with TD-007.
3. **A presigned GET honours `ResponseContentType` and `ResponseContentDisposition`** on SeaweedFS,
   as on S3.

### What can only be checked afterwards

- **Whether the bytes really are the declared type.** A POST policy fixes the declared
  `Content-Type`, not the content: HTML can be uploaded labelled `image/png`. So the API must
  confirm the object after upload:
  - HEAD: it exists and its size is within the limit;
  - a ranged GET of the first bytes, checked against the format's magic number.
- **Whether the image decodes safely:** within dimension and pixel limits, and not a polyglot. Only
  decoding and re-encoding proves that (I5).

### CORS and the CSP

- **The bucket CORS rule** must allow `POST` (not only `PUT`) from the web origin, and expose
  nothing extra. SeaweedFS's default answers every origin (contract test comment, `:10-18`), so the
  rule must be set per bucket for local runs to prove anything.
- **The CSP** (`web/vite.config.ts:14-27`) is `img-src 'self' data:` and `connect-src 'self'`.
  - Uploads (an XHR POST to the storage origin) need that origin in `connect-src`.
  - Photos (presigned GET URLs) need it in `img-src`.
  - Today there is no build setting for it; `VITE_API_ORIGIN` is the only one.

## I5 — Image handling

| Option | What it needs in the production image | Notes |
|---|---|---|
| **GD in the worker** | `install-php-extensions gd` in `api/Dockerfile:53` (libjpeg, libpng, libwebp; a few MB). The host PHP already has GD with JPEG, PNG and WebP, and `exif`. The current image has none of them (`php -m` shows only `fileinfo`) | Enough for decode, resize and re-encode of JPEG, PNG and WebP. Re-encoding drops EXIF and other metadata as a side effect. JPEG orientation must be read first (`exif_read_data`, which needs the `exif` extension) or the image is rotated wrong |
| Imagick or libvips | ImageMagick or libvips libraries (tens of MB) and their CVE history | More formats than we allow; a larger attack surface |
| No processing | Nothing | Originals are served with EXIF (GPS) and polyglot risk; full-size photos used as 28px avatars |

Decompression-bomb limits, applied before decoding:
- `getimagesize()` reads only the header. Refuse above a pixel budget (for example 40 MP) and a
  side limit (8,000 px).
- The worker's `memory_limit` (256M, `api/docker/php.ini:8`) bounds GD: an RGBA bitmap is about
  4 bytes per pixel, so 40 MP is about 160 MB.
- The byte limit is enforced at upload by the POST policy.

## I6 — Serving a profile photo to many viewers

Constraint: the web app authenticates with a bearer token in `localStorage` (TD-012). An `<img>`
cannot send it, so an image URL must work without the token.

| Option | Cost per view | Caching | Security |
|---|---|---|---|
| **(a) Presigned GET URLs inside API responses, with a time-bucketed signature** (the signing time rounded down to a window, so every response in that window carries the same URL) | Signing is a local HMAC, with no S3 call. One S3 GET per image per viewer per window (S3 GET is about $0.0004 per 1,000) | The browser caches within the window, because the URL is unchanged | Short-lived; issued only after the policy check; forced `image/webp`, `inline` |
| (b) A presigned URL per response, signed at the request time | The same signing cost | **None:** every response yields a new URL, so every list view refetches every photo | The same |
| (c) An API redirect endpoint (`/files/{id}` → 302) | An API request per image | Weak | Needs cookie auth: an `<img>` cannot send the bearer token |
| (d) A public-read prefix or a CDN | The cheapest | The best | Breaks the private bucket and makes private profiles' photos public: rejected |

Small variants matter more than the URL scheme. A 128px WebP is about 5 KB, against megabytes for a
phone photo. A Team page of 50 members costs 50 small GETs per viewer per window.

## Premises overturned

1. **"The API issues a presigned PUT"** (architecture §11, kickoff D4). A presigned PUT cannot
   enforce size or content type (probe 1). The plan proposes a presigned **POST policy**. The intent
   of D4 stands: the browser uploads directly, the API confirms, and bytes never pass through the
   API.
2. **"Content type checked … from the stored object"** (D7). The stored object's `Content-Type` is
   whatever the uploader declared. Only the bytes prove the type, so the confirmation reads the
   first bytes, and the worker decodes the image.
3. **One `files` table with `company_id?`** (03-DATA-MODEL §4) cannot meet the tenancy invariant
   (D5). Two tables are proposed (I3).
4. **The data model's profile links** (imdb, linkedin, website, instagram, vimeo) do not match the
   prototype (imdb, instagram, linkedin, facebook). Links are `jsonb`, so either set needs no
   schema change.
5. **The prototype has no profile visibility control,** and "connections" there is a social graph,
   not a visibility level (D3).
6. **The prototype never shows photos in lists** (`avatar()` 1395-1398): only the profile and the
   mini card use them. D8 asks for photos in the sidebar and on the Team list: an addition to the
   prototype, not a copy.
7. **The production image has no image library.** GD (with `exif`) is a new extension for clearance.
8. **There is no "Platform" domain folder yet** (`api/app/Domain/` holds Identity and Tenancy). The
   domain-boundary arch test (`api/tests/ArchTest.php:16-31`) picks a new folder up automatically.
9. **There is no company settings page in the web app.** `PATCH /api/v1/company` exists
   (`api/routes/api.php:46`, owners and admins: `CompanyPolicy.php:23-26`), but only the members
   page uses the company API.
10. **The old platform has a live key-binding defect** (I1). It is out of scope here, but Pedram
    should know.
