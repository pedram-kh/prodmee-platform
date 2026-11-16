# P2-03 inventory — documents, cover, auto-fill, Sícala attachments

Status: Read-only inventory · 2026-11-16 · Author: Claude Code · Branch `chunk/p2-03-documents`
(from `main` at `2df8149`, which matched `origin/main`)

PROD-DATA RISK: NONE — read-only; one new docs file. Nothing was written anywhere.

Sources:
- the prototype `docs/reference/prodmee-slate-content-crew-ep_vJul23l.html` (vJul23; "line" below
  means a line of this file). Lines 5079 (`EP_APP_HTML`) and 5429 (`CREW_APP_HTML`) are embedded
  apps and are excluded;
- the old platform under `content.prodmee/`, read-only (no `.env*` opened). **A/** =
  `prodmee-slate-api/`, **W/** = `prodmee-slate-web/`, **M** =
  `A/database/migrations/2026_06_14_200000_create_slate_schema.php`;
- this repository at `2df8149`.

---

## Premises overturned

1. **"Internal" in the prototype means "not on a share link", not "hidden from externals".** Scripts,
   bible and budget carry an `Internal` badge titled "Never shown to clients" (3358, 3442, 3536), yet
   the read-only one-pager shows every collection to any viewer, externals included, with Open,
   Download and "Discuss with assistant" (2521–2526; externals open it with `internal:false,
   edit:false`, 1746–1747). The old platform does the same: the files relation is always loaded
   (`A/app/Http/Controllers/ProjectController.php:14`) and an external's read-only modal lists every
   file, budget included (`W/src/components/ProjectModal.vue:242`). Neither source has a per-audience
   rule for files; P2-02's audiences (external, partner_read, partner_edit) must be extended to them.
2. **"Client-visible" is a hard-coded badge, and the share page contradicts its own banner.** The
   Files and Pitch deck headings show `👁 Client-visible` whenever the block is editable; no per-file
   flag sets it (2284, 3390). The share page always appends decks, files and links
   (`shareMaterialsHTML`, 4057–4067; 2258–2265) while the share modal says the client sees "format,
   genre, stage and logline only" (2195). Share links and showcases are P2-04; this chunk must still
   decide which collections *could* ever be client-visible (TD-050).
3. **The upload pipeline as built is image-only end to end; little of it is reusable unchanged.**
   `ConfirmUpload` knows only JPEG, PNG and WebP magic bytes (`api/app/Domain/Platform/Actions/
   ConfirmUpload.php:29-33`); `ProcessUpload` always decodes, re-encodes to WebP and deletes the
   original (`ProcessUpload.php:45-62`); `StoredFile::variantKey()` assumes `.webp`
   (`api/app/Domain/Platform/Models/StoredFile.php:44-47`); `Files::urlsForKey` always signs `sm`
   and `lg` WebP `inline` (`Files.php:130-139`); `UploadState` returns `image` only
   (`UploadState.php:8-13`). Documents are served **as uploaded**, which is what TD-028 warned about.
4. **A new collection is a schema change.** Both file tables pin their collections with a check
   constraint: `company_files_collection_check CHECK (collection IN ('company_logo'))`
   (`api/database/migrations/2026_11_13_000002_create_company_files_table.php:41`; the user table at
   `…000001…:41`). Structure only (no row written), but a migration.
5. **The data model's unified `files` row is gone; its columns are not.** 03-DATA-MODEL line 94
   designed `files (owner_type, owner_id, collection, name, label, checksum, visibility, is_current,
   version, …)`; P1-04 split it into `company_files`/`user_files` (lines 102–110) and lines 120–122
   say "Not built yet: `owner_type`/`owner_id`, `name`, `label`, `checksum`, `visibility`,
   `is_current`, `version`; they arrive with the first document collection". `owner_type`/`owner_id`
   cannot come back as written: a polymorphic owner breaks contract 8 (the C-or-P rule). How a file
   belongs to a project is a design question (Q13).
6. **A partner's upload through setter S7 would create the owner's row.** `RequestUpload` takes the
   company from `CurrentCompany::require()` (`RequestUpload.php:38-39`), which inside S7 is the
   owner (`api/app/Support/Tenancy/CurrentCompany.php:133-136`). That may be right (the owner owns
   its project's files), but it is a cross-company write that must be listed. Also: the processing
   job declares its company (`ProcessCompanyFile.php:14, 26-29`) and runs through `WithCompany` →
   `runAs` (`api/app/Support/Tenancy/WithCompany.php:17-22`), which S7 refuses
   (`CurrentCompany.php:97-99`); it is safe only because it is queued, never sync.
7. **A partner cannot see the owner's files through today's file reads.** `Files::imageUrlsMany`
   reads rows through the company scope (`Files.php:67-85`), and X5b lists no file table
   (`docs/security/tenancy.md:138`). A shared project's cover or documents need a new X5 read.
8. **Auto-fill in both sources reads PDFs natively, with no text extraction.** The prototype sends
   whole PDFs as base64 `document` blocks and images as `image` blocks (2655–2660); only
   spreadsheets go through text (`budgetToText`, 3562–3575). The old platform does the same on the
   server (`A/app/Http/Controllers/AiController.php:159-172`). So server-side auto-fill needs no PDF
   parser; the size limits that matter are the Messages API's.
9. **"Only empty fields" is not what the prototype does for format.** Text fields are filled only
   when empty (2673), but format is overwritten (`afFillSelect('f_format',obj.format,true)`, 2674).
   The old platform fills only empty fields, client side (`W/src/components/ProjectModal.vue:131-144`).
   Neither saves: the person reviews and saves (prototype 2677; old `AiController.php:141, 202`).
10. **The prototype's PDF cover picker is a Sícala action, not an edit-form feature.**
    `pickBestPdfPage` and `pdfPageToImage` (3911–3934) are called only from the assistant actions
    `set_cover_from_file` and `place_file` with slot `cover` (3086–3098, 3233). The edit form uploads
    an image only (2547–2553, 2632–2638) and has no PDF-cover button.
11. **Nothing is dropped into the prototype's chat.** The only `ondrop` handlers are the board's
    columns (1686, 1879); files come in through the paperclip (`asstFileInput`, 1327–1328;
    `onPickAsstFiles`, 3601–3606) or "Discuss with assistant" on a project file. Attached project
    documents are **re-sent on every message** until detached (`asstDocs` is never cleared; blocks
    prepended to the latest user message, 3287).
12. **The old platform's TD-030 hole reaches chat attachments too, and is wider than "the browser
    chooses the key".** The presign step builds the key on the server
    (`A/app/Http/Controllers/FileController.php:31-33`), but `store` accepts any string as `key`
    (`:53`) and saves it as is (`:74`); chat attachments read any key the client sends
    (`AiController.php:112`). A phase 8 import must re-verify every key.
13. **Sícala cannot carry a document today, and its contract test would not notice one.** The send
    request accepts only `text`, `screen`, `projectId` (`api/app/Domain/Sicala/Http/Requests/
    SendMessageRequest.php:16-23`); `api/tests/MessagesApi.php` checks text, tool and thinking
    blocks and has no rule for `image` or `document` blocks (its M5 would flag them in a system
    message, `:214-216`).
14. **The server image cannot render a PDF page.** It installs `pdo_pgsql redis opcache intl pcntl
    gd exif` and no system package (`api/Dockerfile:56`); GD cannot read PDF; there is no Imagick,
    Ghostscript, Poppler or libvips, and no PDF package in `api/composer.json:10-19`.

---

## I1. Files on a project (prototype)

- **Kinds:** `fileKind` (2270–2275) → `image`, `pdf`, `video`, `ppt` (presentation types and
  `.ppt/.pptx/.key`), else `file`; labels IMG/PDF/VID/PPT/FILE (2276); thumbnail for images
  (2277–2280); `fmtBytes` (2269).
- **`filesBlock(p, editable)`** (2281–2298): heading "Files · N"; when editable, the
  `👁 Client-visible` badge (2284), Upload (2285) with a hidden input that has `multiple` and **no
  `accept`** (2286); each row name, kind and size (2289); "Discuss with assistant" for pdf, image and
  file kinds (`attachProjectFile`, 2291); Open (`target=_blank`) and Download (`download=name`) when
  the file has a URL (2292–2293); Remove when editable (2294); empty text "No files yet — upload
  decks, scripts, sizzles, stills, video…" (2296).
- **Upload:** `triggerUpload` (2319) → `onPickFiles` (2320–2331) stores per file `{id, name, type,
  size, kind, url}` (2327), the `url` a base64 data URL kept inside the project object. No label,
  date or uploader; order is upload order. Everything is saved as one JSON string in
  `window.storage` (`Store`, 1401–1405). **No size, count or type limit anywhere.**
- **Remove:** `removeFile` (2332), from the edit form.
- **Who:** no role check inside these functions; they are reached only from the edit form
  (`filesBlock(p,true)`, 2586, in `openEdit` 2532), which opens for `['admin','member']` (1747,
  2481). Everyone else, externals included, gets `filesBlock(p,false)` on the one-pager (2521).
- **Where files reach clients:** the project share link always appends decks, files and links
  (`renderShareView` 2258–2265 → `shareMaterialsHTML` 4057–4067); a showcase includes them unless
  `sc.shareDocs === false` (4075; checkbox "Let the client view & download documents (pitch deck and
  files)", 4037, on by default). With `share:true` the one-pager itself hides Files, Scripts, Bible
  and Budget (2514–2527). Share and edit are gated by `canShareProject()` (admin, member; 2876).

## I2. Collections (prototype)

All four share the record `{id, name, type, size, kind, url, label:''}`; the label is edited inline
(`.scr-label`); no date, uploader or version; append order; count in the heading; no limits.

| Collection | Heading and badge | Accepted | Lines |
|---|---|---|---|
| Scripts (`p.scripts`) | "Scripts · N", `Internal` ("Never shown to clients") | `.pdf, image/*` | 3351–3382 (badge 3358, accept 3360, record 3379); placeholder "Label (e.g. Episode 1)" 3364; "one per episode for a series" 3371 |
| Pitch deck (`p.decks`) | "Pitch deck · N", `👁 Client-visible` | `.pdf, image/*, .ppt, .pptx, .key` | 3383–3415 (badge 3390, accept 3392, record 3411); "PDF best; PPT/Keynote stored but read as PDF" 3403 |
| Series bible (`p.bible`) | "Series bible · N", `Internal` | `.pdf, image/*` | 3435–3477 (badge 3442, accept 3444, record 3463) |
| Budget (`p.budgetDocs`) | "Budget · N", `Internal` | `.pdf, image/*, .xlsx, .xls, .csv` | 3529–3595 (badge 3536, accept 3538, record 3557); `budgetToText` reads CSV and XLSX with SheetJS 0.18.5 from a CDN (3561–3575) |

Plus the general **Files** block (I1). Upload, Remove and the label render only from the edit form
(2588–2591); the read-only one-pager shows non-empty collections to any viewer (2523–2526). The
**Budget tracker** (`budgetPlan`, 3939) is a separate feature, not a file bucket.

**Other buckets, later chunks (P2-05):**
- **Pre-production documents** (`p.preproDocs`: `breakdown`, `schedule`, `dood`, `contracts`;
  3659–3664, `ensurePrepro` 3666, UI 3683–3694, accept `.pdf, image/*, .xlsx, .xls, .csv` 3690,
  edit admin/member 3699).
- **Production** dailies and shooting plans (`p.production.dailies`, `.plans`, tabs 3759): the
  prototype's **only versions**. Records carry `ts` and `current`; a new upload clears `current`
  and the newest counts (3804–3805, 3846); "CURRENT"/"SUPERSEDED" (3808–3810); "Set as current"
  (`prodSetCurrent`, 3850).
- **Post-production and Delivery** (`p.post`, `p.delivery`; `ensurePostDelivery` 3863,
  `mediaBucketHTML` 3864–3886; video, `.mov .mp4 .mxf .wav .zip`, 2596–2597; inline `<video>` 3876).
- Greenlight quadrant files (`gl.quadrant[q].files`, 2862): not traced further; not in this chunk.

## I3. Cover (prototype)

- **Upload and remove** (edit form 2547–2553): a 150 px preview with `background-size:cover` (465),
  "Upload cover" (`accept="image/*"`), "Remove" when one exists. `onPickCover` (2633–2637) stores the
  image as a data URL in `p.coverImage`, **no crop or resize**; `removeCover` (2638).
- **Where it shows:** the card, 78 px tall, `object-fit:cover` (`.card-cover`, 1701; 105–106); the
  one-pager hero with a gradient, min-height 230 px (2501; 447–448); the share page hero 360 px, 250 px
  under 600 px (180, 195); the showcase gallery, `aspect-ratio:16/10` (4076, 152), a monogram when
  there is none.
- **Ratios and cropping:** `cropImageToRatio(dataUrl, ratio, focus)` (3901–3910): `vertical,
  portrait, poster` 2/3 (the default), `square` 1, `wide, landscape` 16/9, `banner` 16/6, `card`
  16/7; focus left/right/center or top/bottom/center; canvas → JPEG 0.88. Used only by assistant
  actions (3095, 3096, 3103).
- **PDF cover picker:** pdf.js 3.11.174 from cdnjs (`ensurePdfJs`, 3900).
  - `pickBestPdfPage(dataUrl, maxPages)` (3911–3922) considers the first `min(maxPages||8,
    numPages)` pages (3916), renders each at scale 0.7 to JPEG 0.7, and sends them as `image` blocks
    each preceded by "Page i:" (3918). **Images only, no PDF text.** The prompt asks for the "SINGLE
    page that works best as a poster/cover" and "ONLY the page number" (3917). Model
    `state.settings.model || 'claude-sonnet-4-20250514'`, `max_tokens: 10` (3920); usage logged as
    "Cover page selection"; any error falls back to page 1 (3920).
  - `pdfPageToImage(dataUrl, pageNum)` (3923–3934) renders the chosen page at scale 1.6, JPEG 0.85.
  - Reached only through `set_cover_from_file` (`page:"best"`, 3096; search pool 3091, which skips
    `dood`; first image else first PDF when no name is given, 3093) and `place_file` slot `cover`
    (3233). No edit-form button.

## I4. Auto-fill (prototype; the old platform for comparison)

- **UI:** a box "Auto-fill from documents" with "✨ Auto-fill" and a status line at the top of the
  edit form (2542–2546; styles 467–473).
- **Documents and order** (`autofillFromDocs`, 2642–2687): `readableProjectDocs` (3729–3738) takes
  pdf, image and file kinds with a URL from every bucket (PPT, Keynote and video excluded). If any
  **deck or general file** exists, **only those** are used (2646–2648); the order is deck, file,
  script, bible, budget, others. "Upload a deck, script, PDF or image to this project first…" when
  none (2645).
- **Before sending:** the form is read and saved (2653).
- **Budget:** at most **3** content blocks; a base64 budget of **24,000,000 characters** (a document
  too big for what is left is skipped); PDFs whole as `document` blocks, images as `image` blocks;
  spreadsheets as text cut at 60,000 characters, prefixed `[Document: name]` (2654–2660). No DOCX
  support anywhere. "The documents are too large or unreadable for Auto-fill…" (2661).
- **Prompt** (2662): "Respond with ONLY a JSON object (no markdown, no commentary)"; keys title,
  format, tagline, logline, concept, whyNow, references, participants, genre, language, episodes,
  territory, packaging; "Use the document's original language"; format exactly one of Series, Film,
  Documentary, Docuseries, Docufollow, Reality, Vertical; genre "one or two words only"; missing
  fields ""; "Keep values concise".
- **Call:** the browser calls `https://api.anthropic.com/v1/messages` directly with the user's key
  and `anthropic-dangerous-direct-browser-access` (2664; `apiHeaders`, 4088–4093); model the setting
  or `claude-sonnet-4-20250514`, `max_tokens: 1000`.
- **Usage:** `trackUsage(data, 'Auto-fill from documents')` (2666; 4094–4109), cost at $3/$15 per
  million (4087, 4110).
- **Filling:** code fences stripped, `JSON.parse`; text fields filled only when empty (2673, title
  included); **format overwritten** (2674); genre only if empty (2675); notes and tier never; not
  saved: "N field(s) filled from your documents. Review and Save." (2677).
- **Errors:** network → "Auto-fill could not reach the AI…"; else "Auto-fill error: <msg> — you can
  fill the fields manually." (2678–2686).
- **Old platform:** `POST /ai/autofill {project_id}` (`A/routes/api.php:89`), writers only
  (`AiController.php:145-147`); the first 3 PDF or image files of slots script, bible, budget, file
  **and cover**, in database order (`:149-153`); whole files as `document`/`image` blocks (`:159-172`);
  no size budget; `max_tokens` 1000 (`A/config/slate.php:84`); prompt "Extract one-pager fields…
  ONLY a JSON object" (`AiController.php:205-213`); fields whitelisted, empties dropped (`:193-200`);
  nothing saved; a `usage_events` row, feature `autofill` (`:186, 215-230`).

## I5. Sícala and documents (prototype)

- **State:** `asstDocs` (3350) for project documents attached to the chat; `asstPending` (3599) for
  files picked in the chat; chips `renderAsstDocs` (3417), detach (3418), remove pending (3607).
- **"Discuss with assistant":** files `attachProjectFile` (3728), decks `attachDeck` (3415),
  pre-production `attachPreproDoc` (3755), production `attachProdDoc` (3851) → `attachAnyDoc`
  (3720–3727: PDF or image as base64, else text through `budgetToText`, else "isn't a readable
  format"); scripts `attachScript` (3420–3431) and bible `attachBible` (3467–3477) PDF/image only;
  budget `attachBudget` (3576–3595) PDF/image or spreadsheet text.
- **`attachAllProjectDocs(pid)`** (3739–3754): every readable document of the project, from the
  one-pager's "Ask Sícala (N)" (2486; shown when `opts.edit && !opts.share`, 2475). No count or size
  limit.
- **In the chat:** the paperclip (1327–1328, `multiple`, no `accept`) → `onPickAsstFiles`
  (3601–3606). **No drag and drop** (premise 11).
- **Into a message** (`asstDocBlocks`, 3608–3613): text documents as a `text` block
  `[Attached document: name]` with the full text (no truncation); images as `image` blocks;
  everything else as a `document` block `application/pdf`; put before the **latest user message**
  only (3287), and re-sent every turn while attached.
- **Writes:** `executeActionsCore` refuses every action for a non-writer: "⚠ Read-only access —
  changes need an admin/member." (2901–2903).
- **File and project-changing actions** (schema line → handler): `place_file` 2784 → 3222–3246
  (slots cover, budget, script, deck, bible, file, dailies, plans, breakdown/schedule/contracts/dood,
  post, delivery); `set_cover_from_file` 2792 → 3086–3098; `crop_cover` 2793 → 3099–3103;
  `media_link` 2790 → 3070–3076; `edit_media` 2791 → 3077–3085; `set_current` (rules 2817) → 3039;
  `set_field` 2769 → 2986–2988; `create_project` 2756 → 2958–2964; showcases 2797–2798 → 3204,
  3210; `share_link` → 3045. No delete action; "must NOT delete masters" (2827).

**Where the line falls.** *Reading* a document in a conversation — attaching an existing project
document ("Discuss with Sícala", "Ask Sícala (N)") and sending it as a `document`/`image` block —
changes no project and fits this chunk (TD-048's resolution: "images and PDFs as files in a
collection, sent as document and image blocks"). *Changing a project from the chat* — `place_file`
(filing an attached file into a collection), `set_cover_from_file`, `crop_cover`, `set_field` for
auto-fill-by-chat — are proposals that write, and belong with P2-06's Sícala actions. The paperclip
sits on the line: an upload from the chat creates a file that is not yet in any collection; without
`place_file` it can only be read in that conversation (Q10).

## I6. The old platform

- **Tables:** `projects.cover_key` (string, nullable, "S3 key for cover image", M:52; no index);
  `project_files` (M:96–107): `id`, `project_id` → projects `cascadeOnDelete` (:99), `slot` default
  `'file'` (:100), `name`, `label?`, `mime_type?`, `size?`, `s3_key`, timestamps. No uploader,
  status, disk, order or soft delete; no unique on `s3_key`. `showcases.share_docs` boolean default
  true (`A/database/migrations/2026_07_07_000000_create_showcases_tables.php:19`).
- **Upload** (TD-030): the browser asks `POST /projects/{id}/files/presign {filename,
  content_type, slot}` (`W/src/stores/slate.js:170-175`; `A/routes/api.php:70`); writers only
  (`FileController.php:24`, `A/app/Policies/ProjectPolicy.php:19-22`); the server builds
  `projects/{id}/{slot}/{slug}-{random8}.{ext}` (`FileController.php:31-33`) and returns a presigned
  PUT for 10 minutes with the client's ContentType (`:36-40`); the browser PUTs (`slate.js:176-182`)
  then registers `{slot, key, name, label, mime_type, size}` (`slate.js:183-190`), **all taken as
  sent** (`FileController.php:53-57, 74-78`). No size limit on the PUT, no maximum on `size`, no
  server type allowlist, no content check, no scan (types only by the browser's `accept`,
  `W/src/components/ProjectFiles.vue:15-21`: cover `image/*`, script `.pdf,.doc,.docx`, bible
  `+ .ppt,.pptx`, budget `.pdf,.xls,.xlsx,.csv`, file anything).
- **Collections:** the `slot` string `file|cover|script|bible|budget` (M:100;
  `FileController.php:16`); labels "Cover image", "Script / pilot", "Bible", "Budget", "Other
  document" (`ProjectFiles.vue:16-20`); the free `label` is set only by Sícala's `place_file`
  (`A/app/Services/Sicala.php:46, 309`); **no deck slot** (deck is a checklist item,
  `A/config/slate.php:40`); no order (`A/app/Models/Project.php:69-72`); no versions; one cover.
- **Cover:** uploading `slot=cover` deletes earlier cover rows and objects and sets
  `projects.cover_key` (`FileController.php:60-79`); signed GET 30 minutes in the app
  (`A/app/Http/Resources/ProjectResource.php:40, 58-65`), 1 hour on share and showcase
  (`ShareController.php:22-28`, `ShowcaseController.php:217-227`); CSS `object-fit:cover` only
  (`W/src/components/OnePager.vue:101`); no PDF cover.
- **Auto-fill and chat:** see I4; chat attachments are uploaded under `chat-attachments/{userId}/…`
  (`AiController.php:71-91`), at most 5 PDF/image blocks before the latest user message
  (`:101-137`), any key read (`:112`); `place_file` copies into the project and never deletes the
  temporary object (`Sicala.php:257-319`).
- **Downloads and externals:** presigned GET, 30 minutes, in every file resource
  (`A/app/Http/Resources/FileResource.php:22, 26-33`); authorisation only at project list/show
  (`ProjectController.php:27-41`); externals see every file, budget included (premise 1). Share:
  the cover only (`ShareController.php:14-48`). Showcase with `share_docs`: only `slot='file'`
  files (`ShowcaseController.php:135-152, 229-236`).
- **Deletion:** a file is hard-deleted with its object (`FileController.php:89-93`); a deleted project
  cascades its rows **and orphans its objects** (`ProjectController.php:80`; M:99); no lifecycle rule
  (`A/infra/storage.tf`, private bucket, 1–12).
- **What phase 8 must map:** each `project_files` row → a `company_files` row (new id, old-id map)
  in the project's company, `key` re-verified by HEAD (TD-030) and copied into the new key layout,
  `mime` re-sniffed, `size` from the object, `name` → original name, `slot` → collection (`cover` →
  the project's cover, not a document), `label` kept, `created_by` none, `status` ready only when the
  object exists; `projects.cover_key` → a cover file (deduplicated against the cover row);
  `showcases.share_docs` → P2-04; `chat-attachments/*` and the orphans of deleted projects are not
  imported.

## I7. This repository: files as built (P1-04)

- **Tables** (`api/database/migrations/2026_11_13_000001_create_user_files_table.php`,
  `…000002_create_company_files_table.php`, 19–34): `id` uuid; `user_id` or `company_id` (restrict);
  `collection` (32); `status` (`pending, processing, ready, rejected`, check :40); `rejection_reason?`;
  `declared_type`, `declared_bytes`; `s3_key` (200, unique); `mime_type?`; `size_bytes?`; `meta`
  jsonb; `uploaded_by?` (set null); `processed_at?`, `purged_at?`; soft deletes; timestamps; indexes
  (`company_id, collection`), (`company_id, status, created_at`) (:36–37); the collection check
  (premise 4). Header (:11–12): "no owner_type/owner_id, name, label, checksum, visibility,
  is_current or version yet".
- **Models:** `CompanyFile` uses `BelongsToCompany, StoredFile` (`api/app/Domain/Platform/Models/
  CompanyFile.php:35`); keys `company-files/<company>/<file>` (`StoredFile.php:34-37`),
  `…/incoming` (:39–42), `…/<variant>.webp` (:44–47).
- **Upload flow:** the owning domain's controller (e.g. `api/app/Domain/Tenancy/Http/Controllers/
  CompanyLogoController.php:37, 49, 61, 71`) → `UploadRequest` checks declared type and size
  (`api/app/Domain/Platform/Services/Http/UploadRequest.php:23-31`) → `RequestUpload` (rate limit
  :28, uuid7 :30, company from `CurrentCompany` :38–39, a POST policy :48) → `UploadTicket`
  (`UploadTicket.php:9-15`) → the browser posts to storage → `ConfirmUpload` (owner and uploader
  :39–43, 404/409 :44–49, HEAD size :51–59, magic bytes :29–33, 78–90, pending→processing :65–69,
  dispatch :71–73) → `ProcessCompanyFile` (`RunsInCompany`, queue `images`, 3 tries;
  `api/app/Domain/Platform/Jobs/ProcessCompanyFile.php:14-37`) → `ProcessUpload` → `ImageProcessor`
  (type check, pixel limits, GD, EXIF orientation, `cover`/`fit` resize, WebP;
  `api/app/Domain/Platform/Images/ImageProcessor.php:30-135`) → the collection's `onReady` handler
  (`FileCollections.php:56-70`).
- **Short-lived URLs:** `ObjectStore::signedGet(key, type, disposition, start, ttl)` (presigned
  GetObject with forced type and disposition; `api/app/Domain/Platform/Storage/ObjectStore.php:127-139`);
  the start is the 300 s window, the life 900 s (`api/config/prodmee/files.php:39-40`).
- **Variants:** photo 512/128 `cover`, logo 512/128 `fit`, WebP quality 82 (`files.php:19, 28, 43`).
- **03-DATA-MODEL:** lines 115–122 (the shared columns, "Not built yet…", premise 5); 189–190 "Files
  on projects use `files` with collections: `cover`, `script`, `bible`, `budget_doc`, `deck`,
  `media`, `general`."
- **Reusable unchanged:** `ObjectStore` (generic in type and disposition), `UploadTicket` and its
  resource, `UploadLimits`, `RequestUpload`'s company path, `FileRows`, the `RunsInCompany` job
  pattern, `FileCollections::onReady`/`referencedBy`, `Files::remove`, `files:prune` (works from
  `objectKeys()`), and the web's `uploadToStorage` (`web/src/api/storage.ts:24-61`). **Reusable
  for the cover:** the whole image path, with a new collection and its variants. **Must change for
  documents:** the check constraints, `FileCollection`'s image-only fields
  (`FileCollection.php:15-28`), `ConfirmUpload`'s magic table, `ProcessUpload` (a document is kept,
  not re-encoded), `StoredFile::variantKey()`/`objectKeys()`, `Files::urlsForKey`, `UploadState`.

## I8. Storage and limits as built

- **Disks:** `s3` from env, `'throw' => false` (`api/config/filesystems.php:41-52`); `ObjectStore`
  uses the SDK client directly so failures raise (`ObjectStore.php:14-16, 146-154`).
- **Stand-in:** SeaweedFS `chrislusf/seaweedfs:4.53`, buckets `prodmee-local`, `prodmee-test`, port
  `127.0.0.1:9020` (`docker-compose.yml:39-57`; `web/e2e/env.ts:14-15`).
- **Limits:** image types JPEG, PNG, WebP, "no SVG" (`files.php:5, 8`); photo 8 MB, logo 2 MB, 40 MP,
  8000 px (:13–29); upload ticket 300 s (:33); 20 uploads per hour per person and collection (:36;
  `UploadLimits.php:11-20`); retention pending 24 h, rejected 24 h, deleted 30 days (:46–50).
- **Type verification:** (1) declared type and size (`UploadRequest.php:28-29`); (2) the POST policy
  pins key, `Content-Type` and `content-length-range` (`ObjectStore.php:45-56`); (3) confirm: HEAD
  size and magic bytes (`ConfirmUpload.php:51-63, 78-90`); (4) the worker: real type equals declared,
  then decode (`ImageProcessor.php:30-47`). No extension check, no `finfo`.
- **Abandoned uploads (TD-027):** `files:prune --dry-run --limit=500`
  (`api/app/Domain/Platform/Console/PruneFilesCommand.php:25`; user files, then each company under
  `runAs` :41–47; candidates :78–85; referenced kept :93–98), nightly at 03:10 with `--limit=5000`
  (`api/routes/console.php:12`). No bucket lifecycle rule yet.
- **CORS (TD-007):** `storage:cors` sets `POST`, `GET`, header `content-type`, the web origins only,
  never `*` (`api/app/Domain/Platform/Console/StorageCorsCommand.php:26-31, 49-64`); run by the e2e
  seed (`web/e2e/seed.setup.ts:20`). TD-007's text says `PUT`/`GET` (`docs/tech-debt.md:110`); the
  command applies `POST`/`GET` (tracked below).

## I9. TD-028, TD-048, TD-050 (and TD-007, TD-027)

Rows as written (`docs/tech-debt.md`):
- :26 `| TD-028 | No virus scanning of uploads | open | The first document collection (phase 2) |`
  — detail (:295–305): accepted 2026-11-13 because only images are uploadable and every image is
  re-encoded; "documents (phase 2) will be served as uploaded"; resolution "scan before a document
  becomes `ready` (a scanning service or ClamAV in the worker), as a step of the same
  confirm-then-process flow".
- :43 `| TD-048 | Sícala attachments moved to phase 2 (P1-06 P8), recorded only now | open | The first document collection (phase 2, with TD-028) |`
  — detail (:537–545): resolution "images and PDFs as files in a collection, sent as document and
  image blocks."
- :45 `| TD-050 | Files have no `visibility` column yet | open | The first document collection (phase 2) |`
  — detail (:557–565): resolution "a `visibility` column and its rules, with the first documents."
- :13 TD-007 (real bucket CORS, Staging phase) and :25 TD-027 (lifecycle rule for `incoming`,
  Staging phase) are unchanged by this chunk.

**What "the first document collection" obliges this chunk to decide:** all three triggers fire.
- **TD-028:** a document is the first thing served as uploaded. The chunk must either scan or
  re-record the limit with an honest trigger and the mitigations it builds (type allowlist, magic
  bytes, forced `Content-Type` and `attachment` disposition, no HTML/SVG, never inline except PDF
  and images). ClamAV in the worker is a new system package and a signature-update process
  (clearance item); a scanning service is a new external service and secret (clearance item).
  **What can honestly wait for Staging:** the scanner itself, since no environment exists and no
  one outside the team uploads (Q4).
- **TD-048:** reading project documents in a conversation is buildable here (I5); the trigger's
  "with TD-028" ties it to the scan decision.
- **TD-050:** each collection needs an audience rule now (I10). Whether that is a `visibility`
  column or a rule per collection is Q5/Q13; the share audience (`client`) only matters in P2-04.

## I10. Audiences after P2-02

- **Today no project file or cover is returned anywhere.** The only file URLs in API resources are
  images: the company logo (`api/app/Domain/Tenancy/Http/Resources/CompanyResource.php:33`;
  switcher `Tenancy/Queries/MyCompanies.php:43`), people photos (`MemberResource.php:44`,
  `Slate/Http/Resources/CommentResource.php:28`, `ProjectPersonResource.php:22`,
  `PartnerPeopleController.php:80`) and the upload state (`UploadStateResource.php:31`). Projects
  have no file column: "Not built yet: cover_file_id (P2-03)"
  (`api/database/migrations/2026_11_15_100003_create_projects_table.php:19`).
- **How a download is authorised:** the API checks policy and scope, reads the row, then signs a
  presigned GET (`ObjectStore::signedGet`). **The URL itself grants access** until it expires (no
  cookie at storage): 15 minutes from a 5-minute window (`files.php:39-40`); unsigned GETs are
  refused (`api/tests/Feature/StorageContractTest.php:109`); "never logged; pages send no
  referrer" (`docs/05-SECURITY.md:118-120`).
- **Audiences in P2-02:** internal sees everything; external sees no notes, origin, budget or
  comments; partner_read sees the budget but no notes, origin, emails or (read) comments;
  partner_edit adds comments and writes (`api/app/Domain/Slate/Services/ProjectAccess.php`,
  `seesNotes`/`seesBudget`/`seesComments`; tenancy.md X5b, `docs/security/tenancy.md:138`).
- **What each audience should receive (proposal for Q5):**

| Collection | Internal | External | Partner read | Partner edit |
|---|---|---|---|---|
| Cover | yes | yes | yes | yes |
| Pitch deck | yes | yes | yes | yes |
| Scripts | yes | yes (the people they write with) | yes | yes |
| Series bible | yes | yes | yes | yes |
| Budget documents | yes | **no** (P2-02 hides the budget from externals) | yes (D11: partners see the budget) | yes |
| General files | yes | yes | yes | yes |

  Both sources give externals every collection (premise 1); P2-02's budget rule argues against it
  for budget documents.

## I11. PartnerAccess and files

- **Reads:** a shared project's children are read by `PartnerAccess::rows($project, Model)`, which
  drops the company scope and pins `company_id = owner` and `project_id = granted`
  (`api/app/Domain/Slate/Services/PartnerAccess.php:208-218`); options by `loadOptions` (:221–233).
  A project's file rows would be read the same way and need **an X5b addition** (list the file
  table, the collection rule per audience). Signing the URL needs no further row read; the cover could
  also be signed by key convention, as the switcher logo is (X10, tenancy.md:152), once its row was
  read through X5.
- **Uploads by a partner with edit:** every partner write goes through `PartnerWrite::run` (grant
  re-read `FOR SHARE`, 404/403, then `asPartner`; `PartnerWrite.php:36-52`). An upload has three
  steps (request, the browser's POST, confirm); request and confirm would each be a partner write.
  Inside S7 `RequestUpload` creates the row in the **owner** company with `uploaded_by` = the partner
  person (premise 6); `ConfirmUpload` finds it by uploader (:39–43). Processing is queued in the
  owner's company (correct: the owner owns the file). The partner's own log gets the echo after S7
  (walk G2). Removing: only the person's own uploads, or never (Q6).
- **Activity:** an upload inside S7 is written in the owner's log with `as_company_id` (R6) and
  echoed to the partner's (walk G2).

## I12. Sícala as built

- **Content:** the user message is superseded `tool_result` blocks then one `text` block
  (`api/app/Domain/Sicala/Conversations/TurnRunner.php:105-113`); a context message of one text
  block with JSON (`ContextBuilder.php:23-47`), sent as `system` (`Enums/MessageRole.php:17-23`);
  history: the last 40 messages from a user message (`Conversations.php:87-99`), repaired
  (`WireTranscript.php:26-84`); stored as jsonb blocks "exactly as" sent
  (`api/database/migrations/2026_11_14_200003_create_company_ai_messages_table.php:8-10, 21-22`).
  Display and titles read text blocks only (`Transcript.php:37-42`, `TitleWriter.php:94-101`).
- **Adapter:** the official SDK; messages "in the stored wire format, unchanged"
  (`Provider/AnthropicProvider.php:34, 152-172`); an image or document block would pass through.
- **Usage and cost:** one row per call with five token kinds and `cost_micros` in USD
  (`Usage/UsageRecorder.php:19-39`); price valid at the call, each kind rounded up
  (`CostCalculator.php:18-47`); prices in `api/config/prodmee/sicala.php:40-53` (Sonnet 5.5: input
  2,000,000 micros per million tokens, output 10,000,000); monthly cap on the platform key, company
  US$50, personal US$5, warning at 80% (`Usage/Budget.php:20-59`; `sicala.php:36-38`), checked
  before every call (`TurnRunner.php:74, 163`).
- **Limits per message:** 8,000 characters (`sicala.php:29`; `SendMessageRequest.php:16-19`),
  `max_tokens` 4096, 6 tool rounds, 40 history messages (`sicala.php:26-28`), 10 a minute and 200 a
  day (:32).
- **Contract test:** `api/tests/MessagesApi.php` captures the exact body (:40–66) and checks M1–M14
  (:101–310); no `image`/`document` rules (premise 13). `MessagesApiContractTest.php` drives real
  routes on the fake (:79–203). Files that change for an attachment: `SendMessageRequest`,
  `ConversationsController` (:113–123), `TurnRunner` (:105–113), a resolver from file id to block,
  `Transcript` and its resource (show the attachment), `FakeProvider`, `tests/MessagesApi.php`,
  `MessagesApiContractTest`, `LiveAiTest`. Storing base64 in `content` would bloat every row of the
  40-message window; a stored file reference resolved at send time avoids it (Q11).
- **Is this a change to Sícala's core (the live-ai rule of 2026-11-16)? Yes.** The rule names
  streaming, proposals and usage recording as the core; attachments change none of their code, but
  they change what every turn sends (new block types) and what it costs. The offline contract
  accepts any block (premise 13), and `07-TESTING.md` says the fake "accepts any request, so it
  cannot show that Anthropic would" — the reason the live group exists. A PDF `document` block and
  an `image` block are exactly what only the real API can confirm. Recommendation: the kickoff names
  P2-03 as a live-ai chunk, with one new live test per block type (Q12).

## I13. Server-side auto-fill and the PDF cover

- **Where a job would run:** a queued job declaring the owner company (`RunsInCompany`), on the
  `default` queue: `timeout` 60 s, 3 tries, below Redis `retry_after` 90
  (`api/config/horizon.php:224-240`; `api/config/queue.php:71`). One Messages API call with a large
  PDF can take longer than 60 s; the old platform used a 60 s HTTP timeout
  (`A/app/Services/Anthropic.php:51`). A dedicated queue or a longer timeout is a plan item. The
  `images` supervisor is single-process, 80 s (:241–253). `memory_limit` 256M
  (`api/docker/php.ini:8`): a 32 MB PDF base64-encoded is about 43 MB in memory, fine; several at
  once are not.
- **Cost per run, today's prices (estimate, Sonnet 5.5):** a typical 20-page pitch deck as a PDF
  `document` block costs roughly 1,500–3,000 input tokens per page (text plus page image), about
  30,000–60,000 tokens; with ~1,000 output tokens that is **about US$0.07–0.13** (input $2, output
  $10 per million). Three documents (the prototype's cap) could reach US$0.30–0.40. The PDF cover
  pick as the prototype does it (8 small page images, `max_tokens` 10) is about 5,000–8,000 input
  tokens, **about US$0.01–0.02**. These are estimates for the plan; the usage rows will show the
  real cost.
- **Flags:** registered `mail.outbound`, `sicala.enabled` (`api/config/prodmee/flags.php:13, 16`;
  `docs/feature-flags.md:18-25`); no document, auto-fill or attachment flag. Auto-fill would follow
  `sicala.enabled` (it is AI) or get its own flag, off by default (Q9).
- **Rendering PDF pages on the server:** the image has nothing that can (premise 14). Options, each
  a clearance item: Poppler (`pdftoppm`) or Ghostscript as a system package; Imagick plus
  Ghostscript; or rendering in the **browser** with pdf.js (an npm dependency, as the prototype
  does) and uploading the chosen page as an image through the existing image path. Choosing the
  page needs no renderer: the model can read the PDF as a `document` block and answer a page number;
  only turning that page into the cover image does (Q7).

## I14. Where things would go (as built)

- **Project page** (`web/src/doors/slate/ProjectPage.vue`): header actions 156–192 (Edit 166–172);
  the one-pager `<article class="sheet">` 227–297 (hero 228–241, body 242–296); panels 299–304
  (`SharedProjectPanel`, `ProjectPeople`, `ProjectPartners`, `ProjectChecklist`, `ProjectLinks`,
  `ProjectComments`). **Cover:** the hero (228). **Documents:** a panel between `ProjectChecklist`
  and `ProjectLinks` (302–303), the five collections as sections of one panel or one panel each
  (the prototype's one-pager order puts Files, Links, Decks, Scripts, Bible, Budget after the
  production sections, 2514–2527).
- **Edit page** (`ProjectEditPage.vue`): the form 177–289 (title 178 … notes 273, actions 281–288);
  archived blocks editing (173–175). **Auto-fill:** the top of the form, as in the prototype
  (2542); **cover:** next to it (2547), or on the project page with the documents.
- **Card** (`ProjectCard.vue`): link 68–109, head 81–90. **Cover:** a strip above the head (the
  prototype's 78 px, 105–106, 1701); the card's G3 layout and `expectCardFits` apply.
- **Upload UI today:** `uploadToStorage` with progress and abort (`web/src/api/storage.ts:24-61`);
  `useImageUpload` (`web/src/shared/files/useImageUpload.ts:43-119`, image types, polls for
  `ready` with `image`); `PmImageUpload` (`web/src/shared/design-system/PmImageUpload.vue:13, 28,
  61`) used for the logo and the photo. Documents need a non-image variant of the composable and a
  list component; the cover can use `PmImageUpload`.
- **Phone width:** the prototype has one main breakpoint at 760 px (703–726) and no phone rules for
  file rows, auto-fill or the cover preview (rows stay flex with ellipsis, 211–218); the app's own
  phone layout and the e2e phone project (375 px) apply.

## I15. Personal data and security

- **pii-map today:** `user_files.*` (:40), `company_files.uploaded_by` (:41), the non-personal list
  for `company_files` (:103), `profiles.photo_file_id` (:22), `companies.logo_file_id` (:91)
  (`docs/security/pii-map.md`). **New rows needed:** a document's original file name (often a
  person's name: "Ana_Garcia_CV.pdf") and its contents (scripts and budgets name cast, crew and fees)
  are company content that may name third parties, like the one-pager text (:57); `uploaded_by` on
  project files; Sícala messages that carry a file reference.
- **Downloads in the activity log:** nothing is logged for a signed URL today (05-SECURITY: URLs
  "never logged"). Uploads, removals and label changes are writes and would be logged; logging a
  download means logging the signing request, not the URL (Q15).
- **Deletion:** STANDARDS §2.5 "No casual deletion. User content is soft-deleted. Any path that
  removes rows has a test proving it cannot remove more than intended." (`docs/STANDARDS.md:41-42`).
  `Files::remove` soft-deletes (`Files.php:98-101`); `files:prune` removes objects 30 days after
  (`files.php:46-50`). **Archiving a project** soft-deletes the project and touches no child
  (`api/app/Domain/Slate/Actions/ArchiveProject.php:18-30`); writes on an archived project are 409
  (`ProjectPolicy.php:14`). Files would follow: kept, read-only, while archived. A project is never
  hard-deleted today.

## I16. Tests the chunk extends

- **API:** `api/tests/Feature/Platform/FilesTest.php` (server-built key :60; confirm missing :78,
  too large :88, wrong type :99; another user 404, second confirm 409 :109; variants and EXIF :121;
  undecodable and pixel limits :177; URL windows :194; rate limit :211; worker :222);
  `PruneFilesTest.php` (:91–150); `api/tests/Feature/StorageContractTest.php` (POST policy :71–97;
  signed GET forced type and disposition, unsigned refused :109; CORS :122); `ProfileTest.php`
  photos (:233–278); fixtures `api/tests/Fixtures/images/` (no PDF fixture yet).
- **Tenancy:** `api/tests/Feature/Tenancy/CompanyFilesTest.php` (roles :37; refused before a row
  :51; another company's upload 404 :87; another admin cannot confirm :111);
  `Tenancy/CompanyJobsTest.php:25` (RunsInCompany); `Admin/AdminArchTest.php:15, 59`; the
  co-production suite (`api/tests/Feature/Coproduction/*`) for X5 additions.
- **Sícala:** `MessagesApiContractTest.php`, `LiveAiTest.php` (:133–182), `tests/MessagesApi.php`.
- **e2e:** `imageFacts` (`web/e2e/support.ts:326-342`), `FIXTURES` (:345); uploads in
  `company-settings.spec.ts:32-35` and `profile.spec.ts:32-54` (`setInputFiles`, browser refusals of
  SVG and 8 MB + 1); `expectCardFits` (support.ts) for a card with a cover.

---

## Prototype coverage (for the plan)

| Feature or screen | Coverage | Lines (vJul23) |
|---|---|---|
| Files block (upload, open, download, remove, "Discuss") | In the prototype | 2269–2298, 2319–2332 |
| Pitch deck, Scripts, Series bible, Budget documents | In the prototype | 3351–3415, 3435–3477, 3529–3595 |
| Labels on documents | In the prototype | 3364, 3382, 3414, 3466 |
| "Client-visible" / "Internal" badges | Partly: decorative; share pages show decks and files | 2284, 3358, 3390, 3442, 3536, 4057–4067 |
| Cover upload and remove | In the prototype | 2547–2553, 2632–2638 |
| Cover on card, one-pager, share, showcase | In the prototype (share and showcase are P2-04) | 1701, 2501, 180, 4076 |
| Cover cropping to a ratio | Partly: assistant actions only | 3901–3910, 3095–3103 |
| Cover from a PDF page by AI | Partly: assistant actions only | 3911–3934, 3086–3098, 3233 |
| Auto-fill from documents | In the prototype (browser call, user's key) | 2542–2546, 2642–2687 |
| Discuss a document with Sícala; Ask Sícala (N) | In the prototype | 2291, 3415–3431, 3467–3477, 3576–3595, 3720–3754, 2486 |
| Files picked in the chat (paperclip) | In the prototype | 1327–1328, 3601–3613 |
| Filing a chat file into a project (`place_file`) | In the prototype (P2-06) | 2784, 3222–3246 |
| Versions ("CURRENT"/"SUPERSEDED") | In the prototype for production only (P2-05) | 3804–3850 |
| Pre-production, production, post, delivery buckets | In the prototype (P2-05) | 3659–3896 |
| Size, type or count limits | Not in the prototype | — |
| Virus scanning | Not in the prototype | — |
| Per-audience file rules (externals, partners) | Not in the prototype | — |
| Usage cost cap for documents | Not in the prototype (tracking only, 4094–4110) | — |

---

## Questions for Pedram

**Q1. Which collections ship in P2-03?**
- A) The prototype's five: **Pitch deck, Scripts, Series bible, Budget documents, General files**,
  plus the **cover**. Pre-production, production, post and delivery buckets in P2-05.
- B) Fewer now (deck, scripts, cover), the rest later.
- C) All buckets now.
- Recommendation: **A** — the five sit together on the prototype's edit form (2586–2591) and share
  one record shape; the P2-05 buckets bring versions and media.

**Q2. Size and type limits.**
- A) PDF and images (JPEG, PNG, WebP) everywhere; spreadsheets (`.xlsx`, `.csv`) on Budget documents;
  PowerPoint and Keynote on Pitch deck stored but never read by AI ("stored but read as PDF", 3403);
  no Word files; **50 MB** per document, 20 documents per collection per project; images 20 MB.
- B) As A, plus Word (`.docx`) on Scripts and Bible (the old platform accepted `.doc/.docx`,
  `ProjectFiles.vue:15-21`), stored but not read by AI.
- C) Anything (as both sources), with size limits only.
- Recommendation: **A**. Each type needs a content check at confirm (PDF `%PDF-`; XLSX/PPTX a ZIP
  with the right parts; CSV text); every type added is another check and another thing served as
  uploaded. The Messages API reads PDFs up to 32 MB and 100 pages; a larger PDF is stored but not
  sent to AI.

**Q3. Versions ("current version") — now or in P2-05?**
- A) Not in P2-03: documents have a label and an order; versions arrive with production dailies
  and plans (P2-05), the prototype's only versions (3804–3850).
- B) Versions on every collection now.
- Recommendation: **A**.

**Q4. Virus scanning (TD-028).**
- A) ClamAV in the worker now (a system package in the image, signature updates; clearance item).
- B) A scanning service now (an external service and a secret; clearance item).
- C) Recorded limit until the Staging phase: re-point TD-028's trigger to "before the first
  environment that accepts uploads from outside the team (Staging)", and build the mitigations now:
  a type allowlist, content checks at confirm, forced `Content-Type`, `Content-Disposition:
  attachment` for everything but PDF and images, never HTML or SVG, short-lived URLs.
- Recommendation: **C** — no environment exists and nobody outside the team uploads; the
  mitigations are what makes the wait honest.

**Q5. What externals and partners see, per collection.** The table in I10 is the proposal:
everything for everyone who sees the project, except **Budget documents for externals** (P2-02 hides
the budget from them).
- A) The I10 table.
- B) Externals see the pitch deck and general files only; partners see everything.
- C) As both sources: everyone who sees the project sees every collection.
- Recommendation: **A**.

**Q6. May a partner with edit upload?**
- A) Yes, through setter S7: the file belongs to the owner company (`uploaded_by` = the partner
  person); a partner removes only what its own people uploaded; a partner with read cannot upload.
- B) Yes, and may remove any document.
- C) No: partners read documents only.
- Recommendation: **A** — edit partners already change fields, the checklist and links; uploads
  follow, and the owner keeps control of what it uploaded.

**Q7. Cover from a PDF page by AI — now or later?**
- A) Later (P2-06, with Sícala's actions, as in the prototype). P2-03's cover is an image upload,
  through the image path, with one variant for the card and one for the hero.
- B) Now, rendered in the browser with pdf.js (a new npm dependency, a clearance item): the person
  picks or AI suggests a page; the page is uploaded as an image.
- C) Now, rendered on the server (Poppler or Ghostscript in the image, a clearance item).
- Recommendation: **A**.

**Q8. Auto-fill.**
- A) A button only, never automatic; a queued job reads up to 3 documents (pitch deck, then general
  files, scripts, bible, budget; PDFs and images as blocks, spreadsheets as text); the result is
  shown in the edit form as suggestions for **empty fields only** (format included: never
  overwritten); nothing is saved until the person saves.
- B) As A, but it writes the empty fields directly and records the change.
- C) As the prototype: format overwritten.
- Recommendation: **A**.

**Q9. Cost control for auto-fill and attachments.**
- A) They count against the existing Sícala monthly cap (platform key; company US$50) and follow
  `sicala.enabled`; usage rows with feature `autofill` and the conversation's own rows.
- B) A separate monthly cap and a new flag `slate.autofill`, off by default.
- Recommendation: **A** — one budget the company already sees on its usage page; B adds a second
  number to explain.

**Q10. Sícala and documents: what is in P2-03?**
- A) Reading only: "Discuss with Sícala" on a document and "Ask Sícala (N)" attach existing project
  documents to a conversation; the paperclip upload from the chat and `place_file` (filing a chat file
  into a collection) go to P2-06.
- B) As A, plus the paperclip, files kept only for that conversation.
- C) Everything, including `place_file` and the cover actions.
- Recommendation: **A** — it changes no project from the chat (I5), and resolves TD-048.

**Q11. How an attached document travels in a conversation.**
- A) The message stores a **file reference**; the block is built when the turn is sent; a document
  is sent on the turn it was attached and on later turns while it stays attached (the prototype),
  with prompt caching so a re-send costs the cache-read price.
- B) Sent only on the turn it was attached; later turns see its name.
- C) The base64 stored in the message (simplest, bloats every stored row of the 40-message window).
- Recommendation: **A**.

**Q12. Live-ai for P2-03.** Attachments change what every turn sends (I12).
- A) Yes: P2-03 is a live-ai chunk (one new live test per block type: a PDF document and an image),
  and auto-fill's request is checked by the contract test and one live test.
- B) No: H24-style walk steps only.
- Recommendation: **A**.

**Q13. How a document belongs to a project (data model).**
- A) `company_files` gains document collections and the columns 03-DATA-MODEL kept for them
  (`name` = the original file name, `checksum`); a new **`project_documents`** table (C:
  `project_id`, `file_id`, `collection`, `label`, `position`, `added_by`) links a file to a project;
  `projects.cover_file_id` for the cover; the audience rule per collection in code (TD-050 resolved by
  rule, no `visibility` column until shares need one in P2-04).
- B) Columns on `company_files` itself (`project_id`, `label`, `position`, `visibility`).
- C) As the data model's original `files` (owner_type/owner_id).
- Recommendation: **A** — it keeps `company_files` a file store, keeps contract 8, and lets P2-05
  add versions on the link without touching the store. C breaks the C-or-P rule.

**Q14. Removing a document and archived projects.**
- A) Remove soft-deletes the link and the file; `files:prune` removes the object 30 days later
  (existing retention); an archived project keeps its documents, read-only, as everything else (C5).
- B) Remove hides it only; the object is kept until the project is deleted.
- Recommendation: **A**.

**Q15. Activity for documents.**
- A) Uploads, removals, label changes and cover changes are logged (both logs for a partner, walk
  G2); downloads are not.
- B) As A, plus a "downloaded" row each time a download URL is issued.
- Recommendation: **A** — a URL is issued every time a list is shown; B logs reads, not downloads.

**Q16. Who manages documents inside the company.**
- A) As the project's other writes: owners, admins and members on the project upload, label and
  remove; externals read only (prototype: the edit form, admin/member, 1747).
- B) Owners and admins only.
- Recommendation: **A**.

---

## Open items I am tracking but not asking about

- TD-007's text says the CORS rule uses `PUT`/`GET`; `storage:cors` applies `POST`/`GET`
  (`docs/tech-debt.md:110`; `StorageCorsCommand.php:26-31`). A wording fix for the TD row.
- TD-027 (lifecycle for `incoming`) grows with documents of 50 MB; still the Staging phase.
- The queue timeouts (60 s default, 80 s images) against a Messages API call with a large PDF (I13).
- `memory_limit` 256M against several base64 PDFs in one job (I13).
- The old platform's untracked `chat-attachments/*` objects and the objects orphaned by deleted
  projects: not imported in phase 8 (I6).
- Share links and showcases (`shareMaterialsHTML`, `share_docs`): P2-04; the I10 table gains a
  `client` column then.
- A PDF fixture for tests (`api/tests/Fixtures/` has images only).
- The card cover and the G3 layout: `expectCardFits` must include the cover strip at the 190 px
  column and 375 px.
- 03-DATA-MODEL line 94 (the unified `files` design) should be marked superseded when the plan's
  data model lands.

---

## Rulings (Pedram, 2026-11-16)

| Q | Ruling |
|---|---|
| Q1 | A — pitch deck, scripts, series bible, budget documents, general files, and the cover; the other buckets in P2-05 |
| Q2 | **B** — as A, plus Word files (`.docx`) on scripts and the bible, stored but never read by AI |
| Q3 | A — no versions in P2-03 |
| Q4 | C — no scanner until the Staging phase; the mitigations are built now |
| Q5 | A — the I10 table: everyone who sees the project sees every collection, except budget documents for externals |
| Q6 | A — a partner with edit uploads through setter S7; removes only its own people's uploads; a read partner cannot upload |
| Q7 | A — the cover is an image upload; a cover from a PDF page in P2-06 |
| Q8 | A — a button only; empty fields only, format included; nothing saved until the person saves |
| Q9 | A — the existing Sícala monthly cap and `sicala.enabled` |
| Q10 | A — Sícala reads project documents only; the paperclip and `place_file` in P2-06 |
| Q11 | A — a file reference in the message; the block built at send; attached across turns, with caching |
| Q12 | A — a live-ai chunk |
| Q13 | A — `project_documents` link table, `projects.cover_file_id`, the audience rule in code |
| Q14 | A — soft removal; `files:prune` after the retention; archived projects keep their documents read-only |
| Q15 | A — uploads, removals, label and cover changes logged; downloads not |
| Q16 | A — owners, admins and members on the project manage documents; externals read |

The kickoff's locked decisions D1–D17 are in `P2-03-plan.md`.
