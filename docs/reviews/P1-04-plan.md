# P1-04 Profiles and files — plan

Status: Plan, awaiting clearance · 2026-11-13 · Author: Claude Code · Branch
`chunk/p1-04-profiles-files` from `main` `d857294` (= `origin/main`) · Inventory:
`P1-04-inventory.md`

## What we are building and why

- **What it does:** after this chunk, every person has a profile, and files can be uploaded safely.
  - **My profile:** you can edit your name, headline, a short bio, your availability, up to 5 roles
    (the first is your main one), up to 3 places you are based (country and city), up to 6
    languages, your specialties, links (IMDb, LinkedIn, Instagram, Facebook, Vimeo, website) and
    your credits (title, role, year), and choose who can see your profile.
  - **Your photo:** upload a photo, with a progress bar and clear errors. It appears on your
    profile, in the sidebar next to your name, and on the Team list.
  - **Seeing others:** on the Team page, clicking a person opens a small card with their photo,
    main role and headline, and a link to their full profile.
  - **Company settings:** owners and admins get a Settings page for the company's name, default
    language, default currency and logo.
  - **Two small fixes:**
    - forms show the server's own message under the field that is wrong, in your language;
    - the company switcher says "Choose a company" instead of "—" (TD-025).
- **How it works:**
  - **Uploading:** the browser asks the API for permission to upload one specific file. The API
    answers with a short-lived signed form for the storage bucket. That form fixes the file's
    storage name, its declared type (JPEG, PNG or WebP) and its maximum size. The browser then
    sends the file **straight to storage**: it never passes through our API.
  - **Checking:** the browser then tells the API "done".
    - The API checks that the file is really there, is within the size limit, and that its first
      bytes really are an image of the declared type.
    - The background worker then opens the image, refuses one that is too large in pixels or
      broken, and writes new, small copies: 512px and 128px, in WebP.
    - Writing new copies throws away hidden data such as GPS location in a phone photo, and
      anything disguised inside the file. The original upload is then deleted.
  - **Showing a photo:** the API gives the browser a link that is valid for a short time (about 15
    minutes). That happens only after checking you are allowed to see it. The link stays the same
    for a few minutes, so the browser can reuse the picture instead of downloading it again on
    every page.
  - **Where files live:**
    - Files that belong to a company (its logo, and later scripts, budgets and decks) live in a
      company table protected by the same "fail closed" company scope as everything else.
    - Files that belong to a person (their photo, and later a writer's stories or a crew reel) live
      in a personal table.
    - No table has an "optional company".
- **Why this way:**
  - **A signed upload form (POST policy), not a signed upload link (PUT).** I tested both against
    our storage. A signed PUT link accepted a file 50 times larger than declared, and of a
    different type. A signed form refused both, and refused a changed file name (inventory I4).
  - **Re-encoding images in the worker.** Re-encoding is the only reliable way to remove location
    data and hidden payloads, and to make small copies so a Team page with 50 people loads quickly.
    The main alternative was serving the original file as uploaded, as the old platform does. It
    leaks GPS data and sends a 5 MB photo to draw a 28-pixel circle.
  - **Two file tables instead of one with an optional company.** The rule "every company-owned row
    has a company and the scope fails closed" has no exceptions today. One table with an optional
    company would need the first exception, and the arch tests would have to be weakened.
- **What it does not do yet:**
  - No connections, feed or messages (phase 5).
  - No public page for people who are not signed in.
  - No IMDb import: credits are typed by hand.
  - No documents (scripts, decks) and no document processing (phase 2).
  - No virus scanning; no cropping tool (the photo is centre-cropped to a square).
  - No permanent purge of deleted files (tech debt).
- **Risk:**
  - PROD-DATA RISK: NONE (line below).
  - The production image gains the PHP image extension (GD) for clearance.
  - A new build setting tells the web app where storage lives, so its security policy can allow
    uploads and photos from there.
  - The storage bucket's CORS rule gains `POST`.

PROD-DATA RISK: NONE — no environment exists. Six new empty tables (`user_files`, `company_files`,
`profiles`, `profile_roles`, `profile_locations`, `profile_credits`) and one nullable column
(`companies.logo_file_id`). No migration writes a row; no data command.

## What it will look like

The prototype, rendered from `docs/reference/…vJul23l.html` (inventory I2):

| Prototype | What will match | What will differ |
|---|---|---|
| ![My profile](P1-04-screenshots/prototype-desktop-my-profile.png) **My profile** (5594-5659) | The page header with role pill and **Edit profile**; the red mono "PRODMEE SLATE PROFILE" kicker; the hero card with a gradient band, round photo or initials, name and the derived subline "roles · cities · languages"; "Selected credits" and "Specialties" cards with their empty states | No stats row: credits count only. "Prodmee projects" and "Company" are later chunks. Headline and bio shown when filled (the model has them; the prototype does not). A visibility badge for you only |
| ![Edit](P1-04-screenshots/prototype-desktop-my-profile-edit.png) **Edit** (5660-5741) | Inline edit on the same page, Save and Cancel in the header; "EDIT YOUR DETAILS" card: photo + Upload, full name, locations (country + city, up to 3), roles (up to 5, first primary, the same hint), languages (up to 6), availability and specialties side by side; "SOCIAL & PROFESSIONAL LINKS"; credits rows with add and delete | Country and language are chosen from lists, not typed. No "Auto-fill credits from IMDb". Adds headline, bio, visibility and Vimeo and website links. The photo shows an upload progress bar and errors. Server errors appear under the field (D9) |
| ![Phone](P1-04-screenshots/prototype-phone-my-profile.png) **Phone** | One column, the header's Edit button compact | The same F2 one-row header as P1-03 |
| ![Mini card](P1-04-screenshots/prototype-desktop-mini-card.png) **Mini card** (5804-5868) | A popover card: gradient band, photo or initials, name, primary role, cities · languages · credits, availability | Opened from the Team list (the prototype opens it from the feed). No Connect / Follow / Message (phase 5); a **View profile** link instead. Shown as this rendering is the "wants to connect" variant |
| ![Companies](P1-04-screenshots/prototype-desktop-settings-companies.png) **Settings → Companies** (4218-4263) | The logo tile with a two-letter fallback; Upload / Replace / Remove logo | One page for the **current** company (owners and admins), not a platform-admin list of all companies. Adds name, default language and currency (API already exists). The logo is shown on this page and as a small mark beside the company switcher (P11). The wordmark is not replaced (later, with share pages) |

## Design

### Two file tables (D5, P1)

Both live in a new **Platform** domain (`api/app/Domain/Platform`). They share one implementation:
a `StoredFile` trait, one `FileCollection` registry, the upload, confirm and process actions, and
one URL signer.

| Column | `user_files` (scope U) | `company_files` (scope C) |
|---|---|---|
| `id` | uuid v7 | uuid v7 |
| owner | `user_id` → users, not null, indexed | `company_id` → companies, **not null**, leads the index, `BelongsToCompany` |
| `collection` | varchar, check (`profile_photo`) | varchar, check (`company_logo`) |
| `status` | `pending`, `processing`, `ready`, `rejected` | the same |
| `rejection_reason?` | `missing`, `too_large`, `wrong_type`, `undecodable`, `too_many_pixels` | the same |
| `s3_key` | server-built base key: `user-files/<user_id>/<file_id>` (no user input) | `company-files/<company_id>/<file_id>` |
| `mime_type?` | the **detected** type of the stored variant (`image/webp`) | the same |
| `size_bytes?` | the uploaded size (from HEAD) | the same |
| `meta` jsonb | `{width, height, variants: ["lg","sm"]}` after processing | the same |
| `uploaded_by?` | → users, set null | → users, set null |
| `processed_at?`, `deleted_at?`, timestamps | | |

- **Not built yet, from the data model's `files`:**
  - `owner_type` and `owner_id`: a photo is attached by `profiles.photo_file_id`, a logo by
    `companies.logo_file_id`;
  - `name`: no client file name is stored;
  - `label`, `checksum`, `visibility`, `is_current`, `version`.

  They arrive with the first collection that needs them (phase 2 documents), as P1-02 did for
  `companies`. S7 updates `03-DATA-MODEL.md` §4 with the split and this "as built" note.
- **Object keys:**
  - the upload lands at `<s3_key>/incoming`;
  - the worker writes `<s3_key>/lg.webp` and `<s3_key>/sm.webp`, then deletes `incoming`.
- **The rule for the other "C or P" tables** (written into `tenancy.md` and `03-DATA-MODEL.md`): a
  row is owned by a company (C: `company_id` not null, `BelongsToCompany`) or by a person (U:
  `user_id` not null), never optionally both.
  - When a domain needs both, it gets two tables sharing one implementation:
    - `activity_log` → `company_activity` and `account_activity` (P1-05);
    - `usage_events` → `company_usage_events` and `user_usage_events` (P1-06);
    - `ai_conversations` → company-door and personal conversations (P1-06);
    - `checklist_templates` → platform defaults (P) and company copies (C) (phase 2).
  - `notifications` is U only. A company it concerns is a named reference such as
    `about_company_id`, as `posts.as_company_id` already is, and is never used to scope.
  - The arch test is unchanged: it binds `company_id`, and these designs never use that name for
    anything but ownership.

### Collections (D6)

`config/prodmee/files.php`, read by the `FileCollection` registry:

| Collection | Table | Types | Max bytes | Max pixels | Variants | Who uploads | Who reads |
|---|---|---|---|---|---|---|---|
| `profile_photo` | `user_files` | JPEG, PNG, WebP (no SVG, no GIF) | 8 MB (P4) | 40 MP, sides ≤ 8,000 | `lg` 512×512, `sm` 128×128, centre-cropped square, WebP | the user, for themself | whoever may see the profile (P7) |
| `company_logo` | `company_files` | the same | 2 MB (P4) | 40 MP, sides ≤ 8,000 | `lg` fit within 512×512, `sm` within 128×128, aspect kept, WebP | owners and admins (`CompanyPolicy::update`) | any active member of that company |

- The owning domain registers what happens when a file becomes ready:
  - Identity sets `profiles.photo_file_id`;
  - Tenancy sets `companies.logo_file_id`.

  Both run through the owning domain's `Services` (STANDARDS §5.1), and the previous file is
  soft-deleted.

### Upload flow (D4, D7)

1. **Ask.** For example `POST /api/v1/me/profile/photo/uploads` with `{content_type, size_bytes}`.
   - **Checks:** the policy; the type in the allowlist; the size within the maximum; a limit of 20
     upload requests per user per hour.
   - **Creates** a `pending` row.
   - **Returns:**
     - `{upload: {id, status}, form: {url, fields}, max_bytes, expires_at}`;
     - a **POST policy**, valid 5 minutes, with:
       - `key` = `<s3_key>/incoming` exactly;
       - `Content-Type` = the declared type exactly;
       - `content-length-range` 1…`size_bytes` (the declared size, itself ≤ the maximum).
2. **Upload.** The browser posts the form straight to storage (XHR, with progress events).
3. **Confirm.** `POST …/uploads/{id}/confirm`, only by the user who asked, and only while
   `pending`.
   - **HEAD:** the object exists; its size is ≤ the limit.
   - **A ranged GET of 16 bytes:** the magic number matches the declared type (JPEG `FF D8 FF`;
     PNG `89 50 4E 47 0D 0A 1A 0A`; WebP `RIFF….WEBP`).
   - **Then:** the status becomes `processing` and the `ProcessImage` job is queued, answering
     `202`. Otherwise `422` with a reason, the row becomes `rejected`, and the incoming object is
     deleted.
4. **Process,** in the worker:
   - `getimagesize` on the header: the pixel and side limits;
   - decode with GD and apply the EXIF orientation;
   - write the variants as WebP (quality 82), with object metadata `Content-Type: image/webp` and
     `Cache-Control: private, max-age=900`;
   - delete `incoming`;
   - set `ready` with `meta`, then call the collection's "ready" handler.

   Any failure ends `rejected` with a reason, and the incoming object is deleted.
5. **Poll.** The web app polls `GET …/uploads/{id}` once a second, for up to 30 seconds, until
   `ready` or `rejected`.

**Downloads:**
- **Images:** presigned GETs of a variant, with `ResponseContentType: image/webp` and
  `ResponseContentDisposition: inline`, signed with a **time-bucketed** start (P6).
- **Never logged:** URLs appear only in response bodies, which nothing logs. Pages send no referrer
  (P1-02 C2).
- **Visibility:** a file the viewer may not see answers `404`. For a profile photo that means the
  profile is invisible to the viewer. For a company file it means another company: the scope throws
  inside the request and `404` follows.

### Profiles (D2, D3)

- **Tables** as `03-DATA-MODEL.md` §2:
  - `profiles`, with `photo_file_id?` → `user_files` (set null), `languages text[]`,
    `skills text[]`, `links jsonb`, and `visibility` (`public`, `connections`, `private`, default
    per P8);
  - `profile_roles`, `profile_locations` and `profile_credits`, each with `position`.
- **No row is written until you save.** `GET /me/profile` returns a default built from your
  account name, with `saved: false`.
- **Saving** is one `PUT /api/v1/me/profile` (P9) that replaces the whole document in one
  transaction: the profile row, plus its own roles, locations and credits (delete this profile's
  child rows, insert the new ones).
  - A test proves no other profile's rows are touched (STANDARDS §2.5).
  - `source` is always `manual` and `verified` always false: neither is accepted from the request.

**Limits and rules (P10):**

| Field | Rule |
|---|---|
| `display_name` | 1–120 characters |
| `headline` | ≤ 120 characters |
| `bio` | ≤ 2,000 characters |
| `availability_note` | ≤ 160 characters |
| `languages` | ≤ 6 distinct ISO 639-1 codes |
| `skills` | ≤ 20, each 1–40 characters, distinct case-insensitively |
| `links` | keys `imdb`, `linkedin`, `instagram`, `facebook`, `vimeo`, `website`. Each is an `https` URL ≤ 300 characters; the known networks must be on their own host (`imdb.com`, `linkedin.com`, …, subdomains allowed) |
| roles | ≤ 5, label 1–60 characters |
| locations | ≤ 3: an ISO 3166-1 alpha-2 country and a city ≤ 80 characters |
| credits | ≤ 50: title 1–150 characters, role 1–80 characters, year 1900 to next year + 5 |

**Who may see a profile (P7):**

| Route | Shows |
|---|---|
| `GET /api/v1/profiles/{user}` | Your own always. Another person's if `public`. `private` and `connections` are `404` |
| `GET /api/v1/company/members/{member}/profile` (company middleware) | The full profile of an **active member of the current company**, whatever its visibility. This is in-tenant: the membership is a company-scoped row, so it needs no cross-tenant allowlist entry |

`GET /api/v1/company/members` gains each member's photo URLs and a card summary: headline, primary
role, cities, languages, credit count. It reads them through `Identity\Services\Profiles`.

### Company logo and settings (D6, D8)

- **Migration:** `companies.logo_file_id?` → `company_files`, set null.
- **Endpoints** (company middleware, `CompanyPolicy::update`):
  - `POST /company/logo/uploads`
  - `POST /company/logo/uploads/{id}/confirm`
  - `GET /company/logo/uploads/{id}`
  - `DELETE /company/logo`
- **Responses:** `GET /company` and `GET /me/companies` gain `logo` (sm and lg URLs) (P11).

### Web (D8, D9)

**Pages:**

| Route | Page | Who |
|---|---|---|
| `/profile` | My profile: view, plus an inline edit mode | You |
| `/people/:userId` | A profile view through `GET /profiles/{user}` | Anyone signed in, if visible |
| `/team/:memberId` | The same view, through the company route | Members of the current company |
| `/company/settings` | Company settings (name, default language, currency, logo) | Owners and admins; the nav item shows only to them, and the API enforces it |

**Navigation:** "My profile" is added to the nav. On phones it lives in the drawer, as now.

**Changes to existing screens:**
- **Sidebar user row:** your photo, or initials.
- **Team list:** each row gets an avatar. The name opens a mini card (`PmPopover`) with a "View
  profile" link.
- **Company switcher:** a "Choose a company" placeholder (TD-025). Home shows a matching prompt
  when no company is chosen.

**New components** (only what this chunk needs):
- `PmPopover`, on Reka Popover. Its styles are unscoped and its layer is above the drawer (the
  P1-03 F5 lessons); it is covered by `expectOverlay`.
- `PmImageUpload`: picker, preview, progress, cancel and error.
- `PmChipsInput`: for skills.
- `PmAvatar` gains an optional `src`, with initials as the fallback.

**Uploads** go through `web/src/api/storage.ts`, `uploadToStorage(form, file, onProgress, signal)`.
It is an XHR (`fetch` cannot report upload progress) and lives inside `src/api/`, as
`02-CONVENTIONS` requires.

**Field errors:** `useFieldErrors()` maps the API's `fields` to `PmField` errors on the profile
form and the company settings form. P1-03 P15, option B, applies to the new forms; the existing
forms keep their per-code messages.

**Countries and languages** are lists of ISO codes. Names come from `Intl.DisplayNames` in the
active locale, so no translation keys are needed for 250 countries.

### Security and configuration (D7)

- **CSP:** a new build setting, `VITE_STORAGE_ORIGIN`, adds the storage origin to `img-src` and
  `connect-src`. Nothing else changes.
  - Unset, the policy is exactly today's.
  - `smoke-web.sh` checks both ways: a build without it has no storage origin; a build with it has
    only that origin.
- **Bucket CORS:** a new command, `php artisan storage:cors [--dry-run]` (P12).
  - It sets the configured bucket's rule to the web origins from configuration (`WEB_URL` and
    `CORS_ALLOWED_ORIGINS`), methods `POST` and `GET`, header `content-type`.
  - It never writes `*`.
  - The developer runs it once locally; the e2e seed and CI run it. Production uses Terraform
    (TD-007).
- **The contract test** (`StorageContractTest`) changes from PUT to the POST policy and adds:
  - a too-large upload refused;
  - a wrong type refused;
  - a wrong key refused;
  - a GET with forced type and disposition.
- **Production image:** `install-php-extensions gd exif` (P3). `smoke-image.sh` gains a check that
  the worker can decode and write WebP.

### Tenancy

`company_files` uses `BelongsToCompany` and the existing arch tests cover it. The tenancy suite
for it (D10):
- another company's logo upload id or file answers `404`;
- confirm and poll run only inside the upload's own company;
- the processing job declares its company (`RunsInCompany`).

**No new cross-tenant route.**
- The member profile route is in-tenant.
- The user-file routes have no company.
- The worker job for a user file runs with no company. That is setter S2's "explicitly none", the
  same as any non-company job.

## Sub-steps (each one ends green on its own)

### S1 — Storage contract and the Platform files core (API)

- `StorageContractTest` moves to the POST policy and gains the refusals above.
  `php artisan storage:cors`, with tests.
- `api/app/Domain/Platform/`:
  - migrations `create_user_files_table` and `create_company_files_table`;
  - models `UserFile` and `CompanyFile` (`BelongsToCompany`);
  - `FileCollection` and the registry, from `config/prodmee/files.php`;
  - actions `RequestUpload`, `ConfirmUpload` and `ProcessImage` (job), with `FileUrls` (the
    time-bucketed signer);
  - `Services\Files`: the interface other domains call.
- **The image pipeline** (GD): orientation, crop or fit, WebP, the limits.
  - **Tests** use real image fixtures in `api/tests/Fixtures/images/`: a JPEG with EXIF GPS and
    rotation, a PNG, a WebP, an HTML file named `.png`, a truncated JPEG, a 9,000×10 PNG and a
    pixel bomb. All are generated by a committed script, so none is a mystery binary.
- `api/Dockerfile` gets `gd exif`; `smoke-image.sh` gains the WebP check.
- `pii-map.md` gets rows for both tables.
- **Green when:** the API suite, Larastan, Pint, the image build and its smoke pass.

### S2 — Profiles API (Identity)

- **Migrations:** `create_profiles_table`, `create_profile_roles_table`,
  `create_profile_locations_table`, `create_profile_credits_table`.
- **Models, the profile document, `Services\Profiles`:**
  - for Tenancy, card summaries and member profiles;
  - for Platform, the photo-ready handler.
- **Routes:**
  - `GET` and `PUT /me/profile`;
  - photo uploads: request, confirm, poll and `DELETE /me/profile/photo`;
  - `GET /profiles/{user}`.
- **Policy:** `ProfilePolicy`.
- **Form request** with the limits (P10), localised messages for every new rule in
  `lang/{en,es}/validation.php`, and attributes.
- **Docs:** `pii-map.md` rows; the OpenAPI spec and the generated client.
- **Green when:** the API suite, Larastan, Pint and the contract check pass.

### S3 — Company logo, member cards (Tenancy)

- **Migration:** `add_logo_file_id_to_companies_table` (nullable, set null).
- **Logo endpoints;** `CompanyResource` and `MyCompanies` gain `logo`.
- **Members:** `GET /company/members` gains `photo` and `card`; `GET /company/members/{member}/profile`.
- **Tenancy tests** for company files.
- **Green when:** the API suite, Larastan, Pint and the contract check pass.

### S4 — Web: components, profile pages, settings, team cards

- **Components** (each with a spec and axe): `PmPopover`, `PmImageUpload`, `PmChipsInput`, and
  `PmAvatar` with `src`.
- **API layer:** `storage.ts` (XHR upload) and `useFieldErrors`.
- **Pages and changes:**
  - `MyProfilePage` (view and edit);
  - `ProfilePage` (both routes);
  - `CompanySettingsPage`;
  - the Team list avatar and mini card;
  - the sidebar photo;
  - the nav items;
  - the switcher placeholder and home prompt (TD-025).
- **CSP:** `VITE_STORAGE_ORIGIN`, in `vite.config.ts` and `smoke-web.sh`.
- **i18n:** EN and ES, both complete.
- **Green when:** typecheck, lint, format, Vitest, `i18n:check` and `smoke-web.sh` (both ways) pass.

### S5 — End to end and CI

- **Seed:** the e2e seed runs `storage:cors` for the e2e web origin.
- **`profile.spec.ts`,** desktop and phone:
  - edit the whole profile;
  - upload `photo.jpg` (with EXIF GPS) through the browser to SeaweedFS;
  - see it on the profile and in the sidebar;
  - fetch the shown image and check it is WebP with no EXIF;
  - a too-large file and an SVG are refused, with the message shown;
  - a server field error is shown under its field.
- **`company-settings.spec.ts`:** upload a logo; a member does not see Settings.
- **`team.spec.ts`:** the avatar and the mini card, with `expectOverlay` on the popover.
- **`switch-company.spec.ts`:** the "Choose a company" placeholder.
- **CI:** the `e2e` job builds with `VITE_STORAGE_ORIGIN=http://127.0.0.1:9020`, a one-line
  workflow change.
- **Screenshots** in EN and ES at both widths, including every new overlay.
- **Green when:** `npm run e2e` and `npm run e2e:dev` pass three times in a row; actionlint passes.

### S6 — Tech-debt moves

- TD-025 closed, moved to `tech-debt-closed.md`.
- TD-015 and TD-022 get the trigger P1-07 (D9).
- New rows:
  - **T-a:** purge of soft-deleted files and their objects, and of stale `pending` and `rejected`
    uploads, plus a bucket lifecycle rule for `*/incoming`. Trigger: the Staging chunk.
  - **T-b:** no virus scanning (images are re-encoded; documents are not uploadable yet). Trigger:
    the first document collection (phase 2).
  - **T-c:** no crop tool. Trigger: user feedback.

### S7 — Docs

- `03-DATA-MODEL.md` §2 and §4 "as built" notes, and the C-or-P rule.
- `00-MASTER-ARCHITECTURE.md` §11: POST policy, confirm, process, two tables.
- `tenancy.md` (v1.3): the rule for C-or-P tables, and the company-files tests.
- `05-SECURITY.md`: uploads, images and photo URLs.
- `02-CONVENTIONS.md`: the new components, `storage.ts` and field errors.
- `07-TESTING.md`: image fixtures and the upload e2e.
- `CLAUDE.md` §7: `storage:cors`.
- The review, break-reverts, change log, resumption notes, deploy log (none).

## Tests (by name)

**Storage contract** (`tests/Feature/StorageContractTest.php`, SeaweedFS):
1. `a POST policy upload succeeds for the exact key, type and size range`
2. `a POST policy refuses a body larger than the range`
3. `a POST policy refuses a different content type`
4. `a POST policy refuses a different key`
5. `a presigned GET forces the response content type and disposition`
6. `storage:cors sets the web origins only, never *` (and `--dry-run` writes nothing)

**Files core** (`tests/Feature/Platform/`):

7. `requesting an upload returns a policy bound to a server-built key with no user input`
8. `an upload request is refused for a type outside the collection (svg, gif, pdf), a size over the
   maximum, zero bytes, and an unknown collection`
9. `confirm rejects a missing object, an object larger than the limit, and bytes that are not the
   declared type (HTML named png)`
10. `confirm by another user, or of an upload that is not pending, is 404 or 409`
11. `processing writes lg and sm WebP variants, applies EXIF orientation and keeps no EXIF`
12. `processing rejects a truncated image, an image over 40 MP and a side over 8,000 px, and deletes
    the incoming object`
13. `a ready photo replaces the previous one, which is soft-deleted (row kept, deleted_at set)`
14. `photo URLs are stable within a time window and change in the next`
15. `upload requests are rate-limited per user`

**Profiles** (`tests/Feature/Identity/ProfileTest.php`):

16. `GET me/profile without a profile returns a default and writes no row`
17. `PUT me/profile saves the whole document and returns it`
18. `saving replaces only my own roles, locations and credits` (another profile's rows untouched)
19. `every limit is enforced` (each field, "eligible in every way but one")
20. `source and verified cannot be set by the client`
21. `links must be https and on their own host`
22. `field messages are localised` (EN and ES, Accept-Language)
23. `a public profile is visible to any signed-in user; private and connections are 404 to others
    and visible to the owner`
24. `connections cannot be chosen yet` (P7)
25. `an unauthenticated request is 401`

**Tenancy** (`tests/Feature/Tenancy/CompanyFilesTest.php`, `MemberProfileTest.php`):

26. `another company's logo upload cannot be confirmed, polled or read (404)`
27. `a member cannot request a logo upload; an admin and an owner can`
28. `a member profile is visible inside the company whatever its visibility, and 404 for a user who
    is not an active member there` (disabled member, other company, same user in another company)
29. `members list includes photo URLs and the card summary, with no extra queries per member`
    (query count fixed)
30. The existing arch tests stay green unchanged (`TenancyArchTest`, `WritePathsTest`,
    `ArchTest`); `PersonalDataMapTest` covers the new tables.

**Web** (Vitest; every spec ends with axe):

31. `PmPopover opens from its trigger, traps nothing, closes on Escape and outside click, returns
    focus`
32. `PmImageUpload shows progress, success, a size error before uploading, and a server rejection`
33. `PmChipsInput adds, removes and refuses duplicates and over-limit entries`
34. `PmAvatar shows the photo, and initials when there is none or it fails to load`
35. `MyProfilePage edits and saves every field; shows server field errors under fields`
36. `uploadToStorage reports progress and rejects on a non-2xx response or abort`
37. `CompanySettingsPage is offered to owners and admins only`
38. `the switcher shows "Choose a company" when none is chosen` (TD-025)
39. `contentSecurityPolicy adds the storage origin to img-src and connect-src only`

**End to end** (Playwright, desktop EN and phone ES):

40. `profile: edit everything, upload a photo, see it on the profile and in the sidebar`
41. `profile photo: the served image is WebP without EXIF; an SVG and an oversized file are refused`
42. `company settings: upload a logo; a member has no Settings`
43. `team: avatars and the mini card` (with `expectOverlay`)

## Break-reverts

| # | Mutation | Expected failure |
|---|---|---|
| BR1 | Presign with a PUT (`temporaryUploadUrl`) instead of the POST policy | 2, 3, 4 |
| BR2 | Drop `content-length-range` from the policy | 2 |
| BR3 | Let the client's file name into the key | 7 |
| BR4 | Skip the magic-number check in confirm | 9 (HTML named png) |
| BR5 | Skip the pixel limit before decoding | 12 |
| BR6 | Serve the incoming original instead of the variant | 11, 41 |
| BR7 | Drop the EXIF orientation step | 11 |
| BR8 | Remove `BelongsToCompany` from `CompanyFile` | `TenancyArchTest`, 26 |
| BR9 | `ProfilePolicy::view` allows a private profile | 23 |
| BR10 | The member-profile route skips the active-membership check | 28 |
| BR11 | Accept `verified` from the request | 20 |
| BR12 | Replace roles with a delete not limited to my profile | 18 |
| BR13 | `storage:cors` writes `*` | 6 |
| BR14 | Remove the storage origin from the CSP when set | 39, and the e2e CSP guard (40) |
| BR15 | `PmPopover` styles scoped (the P1-03 F5 trap) | 43 (`expectOverlay`) |
| BR16 | Remove a Spanish key or validation message | `i18n:check`, `TranslationsTest` |
| BR17 | A pii-map row removed | `PersonalDataMapTest` |

## Translation keys

**Web (`src/i18n/en.json`, `es.json`)**, new keys (en | es):

| Key | en | es |
|---|---|---|
| `shell.nav.myProfile` | My profile | Mi perfil |
| `shell.nav.settings` | Settings | Ajustes |
| `company.choose` | Choose a company | Elige una empresa |
| `home.chooseCompany` | Choose a company in the sidebar to start. | Elige una empresa en la barra lateral para empezar. |
| `profile.kicker` | Prodmee profile | Perfil de Prodmee |
| `profile.edit` / `save` / `cancel` | Edit profile / Save changes / Cancel | Editar perfil / Guardar cambios / Cancelar |
| `profile.saved` | Profile saved | Perfil guardado |
| `profile.fields.displayName` | Full name | Nombre completo |
| `profile.fields.headline` | Headline | Titular |
| `profile.fields.bio` | About | Sobre mí |
| `profile.fields.availability` | Availability | Disponibilidad |
| `profile.fields.roles` | Roles (up to 5 — the first is your main one) | Roles (hasta 5; el primero es el principal) |
| `profile.fields.locations` | Where you're based (country and city, up to 3) | Dónde estás (país y ciudad, hasta 3) |
| `profile.fields.languages` | Languages (up to 6) | Idiomas (hasta 6) |
| `profile.fields.skills` | Specialties | Especialidades |
| `profile.fields.links` | Social and professional links | Enlaces sociales y profesionales |
| `profile.fields.credits` | Credits | Créditos |
| `profile.fields.credit.title` / `role` / `year` | Title / Role / Year | Título / Rol / Año |
| `profile.fields.visibility` | Who can see your profile | Quién puede ver tu perfil |
| `profile.visibility.public` | Anyone signed in to Prodmee | Cualquier persona con sesión en Prodmee |
| `profile.visibility.private` | Only you and people in your companies | Solo tú y las personas de tus empresas |
| `profile.add.role` / `location` / `language` / `credit` | Add role / Add location / Add language / Add credit | Añadir rol / Añadir ubicación / Añadir idioma / Añadir crédito |
| `profile.empty.credits` | No credits yet. | Aún no hay créditos. |
| `profile.empty.skills` | No specialties yet. | Aún no hay especialidades. |
| `profile.creditsCount` | {n} credit \| {n} credits | {n} crédito \| {n} créditos |
| `profile.view` | View profile | Ver perfil |
| `profile.notFound` | This profile is not available. | Este perfil no está disponible. |
| `photo.upload` / `replace` / `remove` | Upload photo / Replace photo / Remove photo | Subir foto / Cambiar foto / Quitar foto |
| `photo.hint` | JPEG, PNG or WebP, up to {size} | JPEG, PNG o WebP, hasta {size} |
| `upload.progress` | Uploading… {percent}% | Subiendo… {percent} % |
| `upload.processing` | Processing… | Procesando… |
| `upload.cancel` | Cancel upload | Cancelar subida |
| `upload.errors.type` | This file type is not allowed. | Este tipo de archivo no está permitido. |
| `upload.errors.size` | The file is larger than {size}. | El archivo supera {size}. |
| `upload.errors.rejected` | The image could not be used. Try another one. | No se pudo usar la imagen. Prueba con otra. |
| `upload.errors.failed` | The upload failed. Try again. | La subida falló. Inténtalo de nuevo. |
| `upload.errors.timeout` | Processing is taking too long. Try again in a moment. | El procesamiento está tardando demasiado. Inténtalo de nuevo en un momento. |
| `companySettings.title` | Company settings | Ajustes de la empresa |
| `companySettings.name` / `locale` / `currency` | Name / Default language / Default currency | Nombre / Idioma predeterminado / Moneda predeterminada |
| `companySettings.logo` | Logo | Logo |
| `companySettings.saved` | Settings saved | Ajustes guardados |
| `logo.upload` / `replace` / `remove` | Upload logo / Replace logo / Remove logo | Subir logo / Cambiar logo / Quitar logo |
| `chips.add` / `remove` | Add / Remove {item} | Añadir / Quitar {item} |
| `popover.close` | Close | Cerrar |

**API (`lang/{en,es}/validation.php`):** messages for every new rule used, plus `attributes` for
every new field. Upload rejection reasons are error codes in the envelope (`upload_too_large`,
`upload_wrong_type`, `upload_missing`, `upload_not_pending`), so the web app translates them.

## Dependencies (for clearance)

| Change | Kind | Why |
|---|---|---|
| PHP extensions `gd` and `exif` in `api/Dockerfile` (`install-php-extensions gd exif`) | production image | Decode, resize and re-encode images; read JPEG orientation (P3). The host PHP has both, with JPEG, PNG and WebP support; the current image has neither |
| `VITE_STORAGE_ORIGIN` | web build setting (optional) | The CSP origin for uploads and photos |
| `.github/workflows/ci.yml`: `VITE_STORAGE_ORIGIN` in the `e2e` job; `gd, exif` named explicitly in the three `setup-php` extension lists (today `pdo_pgsql, redis`, lines 77, 185, 361) | workflow | The suite uploads to SeaweedFS and processes images |
| Reka UI Popover | already a dependency (2.11.0) | `PmPopover` |

- No new Composer or npm packages.
- No new environment variable for the API: the limits live in `config/prodmee/files.php`.

## Plan questions

**P1 — File tables (D5, inventory I3).**
- A) **Two tables, `user_files` (U) and `company_files` (C), sharing one implementation,** and the
  written rule for the later C-or-P tables (Design).
- B) One `files` table without `company_id`, guarded by policies only: the company scope is lost
  for company files.
- C) One table with a "platform company" sentinel: fake rows in every query and a leak path.
- **Recommendation: A.** It keeps the invariant absolute and the arch tests unchanged.

**P2 — Upload mechanism (inventory I4).**
- A) **A presigned POST policy** (exact key, exact type, size range), 5 minutes, then confirm.
- B) A presigned PUT, as architecture §11 says, with the checks only after the upload.
- **Recommendation: A.** The probe shows a PUT enforces neither size nor type at upload. With B,
  anyone can put a 5 GB object in our bucket under a valid key before confirmation catches it.
  S7 updates §11.

**P3 — Image processing.**
- A) **In the worker, with GD and `exif`.** Pixel limits checked on the header first; EXIF
  orientation applied; variants written as WebP; the original deleted.
- B) The same, but synchronously inside the confirm request: no polling, but the API downloads
  and decodes images.
- C) No processing: serve the original with a forced type.
- **Recommendation: A.** Architecture §10 puts heavy work in the worker. C leaks EXIF and serves
  megabytes for avatars.

**P4 — Size limits.**
- A) **Photo 8 MB, logo 2 MB;** both 40 MP and 8,000 px a side.
- B) Photo 5 MB, logo 1 MB.
- C) Use your judgment.
- **Recommendation: A.** Phone photos are commonly 3–6 MB. A logo is small.

**P5 — Keep the original upload?**
- A) **No: only the processed variants are kept;** the original is deleted after processing.
- B) Keep the original privately, for a future crop tool or higher resolutions.
- **Recommendation: A.** The original holds the EXIF and anything hidden; a re-upload is cheap.

**P6 — How photos are served (inventory I6).**
- A) **Presigned GETs in API responses, valid 15 minutes,** signed with a start time rounded down
  to 5-minute windows. The URL is the same for 5 minutes, then changes; each is valid at least 10
  minutes after it was last issued. The stored object carries `Cache-Control: private, max-age=900`.
- B) A fresh presigned URL per response: simpler, with no browser caching.
- C) A public prefix or a CDN: rejected (private profiles, private bucket).
- **Recommendation: A.** S1 proves the SDK honours a fixed signing start (test 14). If it does not,
  I will stop and report rather than fall back silently.

**P7 — Profile visibility now (D3).**
- A) **`public`:** any signed-in user sees it. **`private`:** only you, plus members of a company
  you are both active in, through the company route. **`connections`:** not offered and refused
  by validation until phase 5; the column allows it, so no migration is needed then.
- B) As A, but `connections` is accepted and behaves as `private` until phase 5.
- C) As A, but `private` is truly only you: colleagues see initials and name only on the Team page.
- **Recommendation: A.** Offering a choice that does nothing yet (B) misleads. C makes the Team
  page's photo and card useless for the default setting.

**P8 — Default visibility for a new profile.**
- A) **`private`** (only you and your companies' members).
- B) `public` (any signed-in user).
- **Recommendation: A.** Privacy by default; you widen it yourself.

**P9 — Saving the profile.**
- A) **One `PUT /me/profile` with the whole document;** child rows replaced in one transaction.
- B) Separate endpoints for roles, locations and credits.
- **Recommendation: A.** It matches the one Save button. Credits have no references yet that
  replacing would break; verified and IMDb credits (later) will need stable ids, and B can come
  then.

**P10 — Links and limits.**
- A) **Link keys `imdb`, `linkedin`, `instagram`, `facebook`, `vimeo`, `website`** (the data
  model's and the prototype's together). Languages ≤ 6 (the prototype). The limits in the Design
  table.
- B) The data model's keys only (no Facebook).
- C) The prototype's keys only.
- **Recommendation: A.** Links are `jsonb`, so either way needs no schema change. S7 records the
  key list and the languages limit in the data model.

**P11 — Where the company logo shows.**
- A) **The settings page, plus a small mark beside the company name in the switcher**
  (`GET /me/companies` gains `logo`).
- B) The settings page only.
- C) Replace the Prodmee wordmark in the sidebar, as the prototype does.
- **Recommendation: A.** It is useful when switching companies. C conflicts with the product's own
  branding until share pages exist (phase 2).

**P12 — Bucket CORS locally and in CI.**
- A) **`php artisan storage:cors [--dry-run]`** applies the rule from configuration. The developer
  runs it once; the e2e seed and the contract test run it. Production uses Terraform (TD-007).
- B) Rely on SeaweedFS's permissive default locally.
- **Recommendation: A.** B proves nothing about the rule that production needs.

**P13 — The CSP origin.**
- A) **One optional build setting, `VITE_STORAGE_ORIGIN`,** added to `img-src` and `connect-src`
  only.
- B) Derive it at runtime from the API's responses: impossible for a meta-tag CSP.
- **Recommendation: A.**

**P14 — The mini card.**
- A) **A popover (`PmPopover`) opened by clicking the name on the Team list,** with a "View
  profile" link.
- B) A dialog.
- C) No card: the name links straight to the profile.
- **Recommendation: A.** It matches the prototype, and the F5/F6 lessons and `expectOverlay`
  cover it.

**P15 — Who sees Company settings.**
- A) **Owners and admins only:** the nav item is hidden from others, and the API refuses anyway.
- B) Everyone sees a read-only version.
- **Recommendation: A.**

**P16 — Upload requests rate limit.**
- A) **20 per user per hour per collection** (`429` with `Retry-After`, the P1-02 envelope).
- B) None.
- **Recommendation: A.** Each request creates a row and a signed form.

## Open items I am tracking but not asking about

- **T1:** `pending` rows whose upload never arrives, and `rejected` rows, stay. Their purge,
  together with soft-deleted files and an `incoming` lifecycle rule, is tech debt T-a (S6).
- **T2:** the file `id` is the upload id. The browser never sees an object key, only signed URLs
  (STANDARDS §3.6).
- **T3:** `'throw' => false` on the S3 disk stays for the health check. The upload actions use the
  S3 client directly, so failures raise and are handled, not swallowed.
- **T4:** `exif_read_data` is used only for orientation, and the output carries no metadata. A test
  fails if `lg.webp` contains an EXIF chunk.
- **T5:** country and language codes are validated against fixed lists in
  `config/prodmee/locales.php`; the names shown come from the browser's `Intl.DisplayNames`.
- **T6:** profile `headline` and `bio` are plain text. They are rendered as text, never as HTML.
- **T7:** the old platform's key-binding defect (inventory I1) is reported to Pedram. It is not
  touched here, and the old platform stays read-only.
- **T8:** P1-02's `MembersPage` "mounted" warning (P1-03 review, item 19) is fixed in passing when
  the Team page gains avatars: the load ignores aborted requests.
- **T9:** e2e image fixtures and the API test fixtures are produced by a committed generator script.
  The GPS EXIF uses fake coordinates.

## Deploy-log entry

deploy-log entry: none (no environment yet).

## Addendum — C2: pruning stored objects (2026-11-13)

`php artisan files:prune [--dry-run] [--limit=N]` (Platform) removes the **stored objects** of
files that are no longer needed:
- it sets `purged_at` on the row;
- it never deletes a row: rows stay as the record of what was uploaded (STANDARDS §2.5).

It is a data change, so it is a command with a dry run and a count summary (STANDARDS §2.3).

| Case | Condition | Retention before its objects are removed |
|---|---|---|
| Pending, never confirmed | `status = pending` | 24 hours after `created_at` (the policy expires after 5 minutes) |
| Rejected | `status = rejected` | 24 hours after `updated_at` (the job already deleted `incoming`; prune removes any leftover) |
| Replaced photo or logo | soft-deleted when the new one became ready | 30 days after `deleted_at` |
| Removed photo or logo, or any other soft-deleted file | `deleted_at` set | 30 days after `deleted_at` |

Rules:
- **A file still referenced is never removed,** whatever its state:
  - `profiles.photo_file_id` for user files;
  - `companies.logo_file_id` for company files.

  Each collection's owning domain answers "is this file referenced?" through its `Services`.
- **Company files are pruned company by company.** The command lists company ids through
  `Tenancy\Services`. It runs each company inside `CurrentCompany::runAs($id)`, setter S3: the
  command names its company explicitly, and `tenancy.md` lists the file. So no cross-tenant read is
  added.
- **Limits:** `--limit` caps the number of rows handled in one run (default 500). The summary counts
  candidates, referenced and skipped, removed and failed, per table and per case.
- **Dry run:** it reports the same counts and changes nothing: no object deleted, no row updated.
- **Schema:** `purged_at?` is added to both file tables in S1 (in the same new migrations).
- **Scheduling it** (daily) is tech debt, trigger P1-05 (Horizon and the scheduler).

Tests (added to "Tests (by name)"):
- 44 `files:prune --dry-run changes nothing` (objects and rows unchanged; counts reported)
- 45 `files:prune removes objects past retention and sets purged_at, and never touches a referenced
  file` (a soft-deleted file still referenced by a profile or a company is kept)
- 46 `files:prune respects --limit and leaves files inside their retention period alone`
- 47 `files:prune runs company files inside each company only`

Break-revert: BR18, drop the "still referenced" check, which fails 45.

## Rulings

Cleared to build on 2026-11-13 by Claude (CTO), relayed by Pedram.

- **P1–P16 = A throughout:**
  - two file tables;
  - a presigned POST policy;
  - GD in the worker, WebP at 512 and 128;
  - photo 8 MB, logo 2 MB;
  - the original deleted;
  - presigned GETs in 5-minute windows;
  - visibility as proposed, default `private`;
  - one PUT for the profile;
  - six link keys, at most 6 languages;
  - the logo on Settings and beside the switcher;
  - the `storage:cors` command;
  - `VITE_STORAGE_ORIGIN`;
  - a popover mini card;
  - company settings for owners and admins;
  - 20 upload requests per user per hour.
- **Cleared dependencies:** the `gd` and `exif` extensions, `VITE_STORAGE_ORIGIN`, and the CI
  workflow change.
- **Confirmed by Pedram:** photos on the Team list and in the sidebar, as an addition to the
  prototype.

Conditions:
- **C1. Private profiles and externals.** "Members of a company you are both active in" follows the
  member-list rule (`MembershipPolicy::viewAny`). An external does not see other members' private
  profiles or photos through the company route.
  - Negative tests, "eligible in every way but one": same company, active, but external.
  - A break-revert (BR19).
- **C2. Clean-up.** The `files:prune [--dry-run] [--limit]` command, with the retention periods in
  the addendum above.
  - A tech-debt row for scheduling it (trigger P1-05).
  - Tests: the dry run changes nothing; a referenced file is never removed.
- **C3.** `smoke-image.sh` asserts that `gd` (with WebP support) and `exif` are loaded in the image,
  and that the worker role can process one image end to end.
- **C4. The old-platform finding** is recorded:
  - in the review, as an inventory finding;
  - in `MIGRATION-PLAN.md`, as a note for the import: stored file keys from the old platform must
    be validated against their project's prefix before being copied.
- **C5.** These rulings are appended here.
- **C6. The old platform is not fixed** (Pedram, 2026-11-13); it is retired at the phase 8 cutover.
  `tech-debt.md` records it as a "Recorded decision (not debt)": what the defect is, who can exploit
  it, why it is accepted, and that it ends at cutover. The old repository is not touched.

Process: build S1–S7 on this branch, each sub-step green. The CI workflow changes need workflow
clearance before any push, as in P1-03. Nothing is pushed.
