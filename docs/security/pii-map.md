# Personal-data map

Status: v2.8 · 2026-12-09 (LEGACY-01: `company_files.meta.legacy_key`; `legacy_id_map` reviewed, not personal) · v2.7 · 2026-12-06 (P4 content marketplace, written before the code) · v2.6 · 2026-12-06 (CH-011: task_assignees; tasks.assignee_id no longer read) · v2.5 · 2026-12-01 (CH-010: tasks, comments, events, invitees, the subscribe link, users.time_zone) · v2.4 · 2026-11-30 (CH-008: groups; CH-009: production_type reviewed, not personal) · v2.3 · 2026-11-27 (P3: the greenlight tables) · v2.2 · 2026-11-20 (P2-06: Sícala's stored cards; chat files, extracted and transcribed text as built) · v2.1 · 2026-11-19 (P2-05: budget, shortlist, pre-production, distribution list; the outside-people rule applied) · v2.0 2026-11-18 (P2-04: buyers, pitches, share links, showcases; the rule for people outside the platform) · v1.9 2026-11-16 (P2-03: document names and contents, project_documents, the cover) · v1.8 2026-11-15, confirmed against the migrations 2026-11-16 at `f385183` (P2-02 half 2: company_partner_codes, project_companies, partner_project_members, every column listed; v1.7 P2-02 half 1: project_members; v1.6 P2-01: projects, checklist, comments, links, company formats and genres; v1.5 P1-07) · Owner: Claude (CTO)

Every column that holds personal data, and what export and erasure do with it. Rows are added by the
chunk that creates the column; planned columns are listed from `03-DATA-MODEL.md`.

**The coverage test** (`api/tests/Feature/Platform/PersonalDataMapTest.php`, P1-01 P7 = A) reads this
file. It covers every column of a *user-linked* table: `users`, any table with a foreign key to `users`,
any table with a polymorphic owner (`*able_id`/`*able_type`), and any table with an `email` column.
Each such column must appear either in the personal-data table below or in "Reviewed, not personal"
at the end. Otherwise the test fails (`STANDARDS.md` §5.5). Cells are `table.column`, optionally
followed by more columns of the same table (`table.a, b, c`), or `table.*`.

| Table.column | Data | Export | Erasure | Phase |
|---|---|---|---|---|
| users.email | Email | Yes | Replaced with `deleted+<id>@invalid` | 1 |
| users.name | Name | Yes | "Deleted user" | 1 |
| users.last_login_at, email_verified_at | Account activity | Yes | Cleared | 1 |
| profiles.display_name, headline, bio, availability_note | Profile text | Yes | Cleared | 1 |
| profiles.user_id, visibility | Whose profile it is, and who may see it | Yes | Row deleted | 1 |
| profiles.photo_file_id | Photo | Yes (file) | File deleted | 1 |
| profiles.links, languages, skills | Profile data | Yes | Cleared | 1 |
| profile_roles.* | Roles the person works in | Yes | Rows deleted | 1 |
| profile_locations.* | City, country | Yes | Rows deleted | 1 |
| profile_credits.* | Work history | Yes | Rows deleted | 1 |
| login_codes.email, code_hash, attempts, expires_at, consumed_at | Email and a short-lived sign-in code (HMAC only) | No | Rows deleted | 1 |
| personal_access_tokens.tokenable_id, name, last_used_at | Sign-in tokens per device and last use | No | Rows deleted (all tokens revoked) | 1 |
| personal_access_tokens.device_label, country_code | The device a sign-in is on: browser and system family ("Firefox on macOS"), and the country from the load balancer's header (P1-07, P8 = A). Never the raw User-Agent, never an IP address. Kept for the token's life | Yes (the devices list) | Rows deleted (all tokens revoked) | 1 |
| personal_access_tokens.second_factor_at | When this device last passed the platform admin's second factor (P1-07, P1 = A) | No | Rows deleted | 1 |
| user_second_factors.user_id, secret_encrypted, confirmed_at, enrolment_open_until, last_step, failed_attempts, locked_until | A platform admin's second factor: the TOTP secret (encrypted, never returned after enrolment), its state and its attempt counter (P1-07, C1) | No (a credential) | Row deleted (cascade) | 1 |
| user_recovery_codes.user_id, code_hmac, used_at | The second factor's recovery codes, as HMACs only | No (a credential) | Rows deleted (cascade) | 1 |
| (queue) `SendLoginCode` job payload | Email, in Redis for seconds while the job waits | No | Not stored; consumed by the worker | 1 |
| invitations.email | Invitee's email | No (the company's record) | Replaced as users.email | 1 |
| invitations.invited_by, accepted_at, last_sent_at, send_count | Who invited whom, and when it was sent and accepted (audit) | No | Inviter kept as id (set null if the account is deleted) | 1 |
| company_user.user_id, job_title | Membership of a company, and the person's job title there | Yes (own memberships) | Membership disabled; job title cleared | 1 |
| companies.created_by | Who created the company | No | Set null when the account is deleted | 1 |
| failed_jobs.payload, exception | A failed job's payload: a failed sign-in-code job holds an email (P1-05) | No | Deleted 7 days after failing (`jobs:prune-failed`) | 1 |
| (queue) `SendInvitation` job payload | Company and invitation ids only; no email, no token (the token is generated inside the job) | No | Not stored | 1 |
| user_files.* | A person's uploaded files (the profile photo: owner, uploader, sizes, image dimensions, storage key) | Yes (the image) | Objects removed (`files:prune` after soft delete); rows kept as purged | 1 |
| company_files.uploaded_by | Who uploaded a company file (the logo) | No (the company's record) | Set null when the account is deleted | 1 |
| company_files.original_name | The name a document was uploaded under; often names a person ("Ana_Garcia_CV.pdf") (P2-03) | Company export | Kept with the file; removed with the object by `files:prune` after the file's soft deletion | 2 |
| company_files.meta.legacy_key, legacy_size | LEGACY-01: an imported file's key and size on the old platform; the key may contain the file's old name | No (import bookkeeping) | Replaced when run 2's copy is processed (the processed file's meta carries no legacy key) | 2 |
| company_files objects (`project_document`) | A project document's contents: scripts, budgets and decks name cast, crew, fees and third parties (P2-03); P2-06: its extracted or transcribed text (`<key>/text`, and `<key>/text.partial` while a transcription runs) and its first pages as pictures (`<key>/page-N.jpg`), the same contents | Company export | The company decides (not erased with a user); removed by `files:prune` 30 days after removal | 2 |
| project_documents.added_by, deleted_by | Who added or removed a project document (ids; P2-03) | Yes (own) | Set null when the account is deleted | 2 |
| company_ai_messages / user_ai_messages content (`prodmee_document` blocks) | A reference to a document attached in a conversation (id only, never the content) (P2-03) | With the conversation | Deleted with the conversation (`sicala:prune`) | 2 |
| account_activity.user_id, actor_id | A person's own security events (sign-ins, sign-outs, account and profile events): ids only, no IP or device (P1-05 P3) | Yes (own rows) | Kept: append-only, ids and codes only; the account row is anonymised | 1 |
| company_activity.actor_id, subject_id | Who did what to whom in a company (ids) | Yes (own actions) | Kept as ids (append-only); names are resolved at read time | 1 |
| platform_activity.actor_id, subject_id | Who changed a platform setting (ids) | No | Kept as ids (append-only) | 1 |
| content_list_options.created_by, updated_by | Which platform admin added or last changed a format or genre (ids; P4 run 3) | No | Set null when the admin's account is deleted | 4 |
| notifications.* | A person's notifications: who acted, which company, what changed (ids and codes), read and emailed times | Yes | Deleted | 1 |
| notification_preferences.* | A person's notification choices | Yes | Deleted | 1 |
| company_usage_events.user_id | Who used Sícala in a company (id) | Yes (own rows) | Set null: the company's usage record and its cost stay (P1-06 D14) | 1 |
| user_usage_events.* | A person's own Sícala usage: model, token counts, cost, conversation id | Yes | Deleted | 1 |
| company_api_keys.created_by | Who set the company's own AI key (id) | No | Kept as an id; the account row is anonymised | 1 |
| sicala_conversation_files.added_by | Who dropped a file into a Sícala conversation (P2-06) | Yes (own) | Removed with the conversation, or after 30 days if never filed | 1 |
| company_files objects (`sicala_attachment`) | A file dropped into a Sícala conversation: its contents (P2-06: a script, notes, a deck) | Yes (own) | Removed with the conversation, or after 30 days if never filed; a filed copy is the project's document | 2 |
| company_ai_conversations.user_id, title | A person's Sícala conversation in a company: its owner and title | Yes | Deleted with its messages and tool runs (P1-06 D14) | 1 |
| user_ai_conversations.* | A person's own Sícala conversations: owner and title | Yes | Deleted with their messages and tool runs | 1 |
| company_ai_messages.content | Chat content: what the person wrote, Sícala's replies, tool calls and the data tools returned (may include colleagues' names and emails) | Yes | Deleted with the conversation | 1 |
| user_ai_messages.* | A person's own chat content | Yes | Deleted with the conversation | 1 |
| company_ai_tool_runs.arguments, summary, result, decided_by | What Sícala proposed or ran (for an invitation: the invitee's email and name; P2-06: a project's field values, a person's name on a card) and who decided; `summary` is the card as shown (P2-06) | Yes (own) | Deleted with the conversation | 1 |
| user_ai_tool_runs.* | What Sícala proposed or ran in a person's own conversations | Yes | Deleted with the conversation | 1 |
| projects.created_by | Who created a project (id; P2-01) | No (the company's record) | Set null when the account is deleted | 2 |
| tasks.title, description | CH-010: a task's text: company content that may name people (cast, crew, partners) | Company export | Company decides (not erased with a user) | 2 |
| tasks.assignee_id, created_by | CH-010: who did a task (the old single assignee; CH-011: no longer read or written, TD-103) and who made it (ids) | Yes (own: the tasks made by the person) | assignee_id set null when the membership goes; created_by set null when the account is deleted | 2 |
| task_assignees.user_id | CH-011 X3: a person doing a task (one row per task and person) | Yes (own: the tasks assigned to the person) | Deleted with the membership (cascade) | 2 |
| task_comments.body, author_id, deleted_by | CH-010: a comment on a task and who wrote or removed it | Yes (own comments) | Kept with the company; author set null when the account is deleted | 2 |
| events.title, created_by | CH-010: an event's title (may name people) and who made it; a personal event is private to its creator and invitees (K1) | Yes (own personal events) | Personal events deleted with the creator's membership; created_by set null when the account is deleted | 2 |
| event_invitees.user_id, invited_by | CH-010: who is invited to an event, and by whom (ids) | Yes (own invitations) | Rows go with the membership (cascade); invited_by set null when the account is deleted | 2 |
| calendar_feeds.user_id, token_hash, token_encrypted, last_used_at | CH-010: a person's private subscribe link: a credential (hash and encrypted copy, never logged) and when it was last read (no address, no user agent, K3) | No (a credential is never exported) | Deleted with the membership (cascade), on replace, or on turn off | 2 |
| users.time_zone | CH-010: a person's IANA time zone (a setting) | Yes (account export) | Erased with the account | 2 |
| projects.production_type | CH-009: proprietary, coproduction or service. Reviewed: a company's classification of its project, not personal data | — | — | — |
| groups.name | CH-008: a group's name ("Mexico", "Service"), chosen by the company. Reviewed: company content; may name a place or a team, not a person by design | Company export | Company decides | 2 |
| groups.created_by | CH-008: who made a group (id) | No (the company's record) | Set null when the account is deleted | 2 |
| group_members.user_id, added_by | CH-008: who is in a group, and who put them there (ids) | Yes (own: the groups one is in, P5) | A person's rows go when they leave the company (cascade through company_user); added_by set null when an account is deleted | 2 |
| project_groups.added_by | CH-008: who put a group on a project (id) | No (the company's record) | Set null when the account is deleted | 2 |
| projects.participants, notes, packaging, concept, why_now, references_text, logline, tagline, title, language, episodes, territory | A project's one-pager text: company content that may name third parties (cast, crew, partners) (P2-01) | Company export | Company decides (not erased with a user) | 2 |
| project_checklist_items.done_by, done_at | Who ticked a checklist item, and when (P2-01, D7) | No (the company's record) | `done_by` set null when the account is deleted | 2 |
| project_comments.author_id, author_name, body, deleted_by | Internal comments: the author (id; a name only for imported comments whose author is gone), the text, who deleted it (P2-01, P8 = A) | Yes (own) | Author shown as "Deleted user" (`author_id` set null); body kept (company record) | 2 |
| project_links.created_by | Who added a link (id) | No | Set null when the account is deleted | 2 |
| project_members.user_id, added_by | Who is on a project, and who put them there (ids; P2-02) | Yes (own: the projects one is on) | Rows kept while the account exists (they give nothing without an active membership); the account's erasure decides (TD-042) | 2 |
| partner_project_members.user_id, added_by | Who of a partner company works on a shared project, and who put them there (ids; P2-02 half 2) | Yes (own: the shared projects one is on) | Rows kept while the account exists (they give nothing without an active membership and an active partnership); the account's erasure decides (TD-042) | 2 |
| project_companies.invited_by, decided_by | Who invited a partner company, and who of the partner accepted or declined (ids; P2-02 half 2) | Yes (own) | Kept with the partnership; set to null when the account is deleted | 2 |
| company_partner_codes.rotated_by | Who made or rotated the company's partner code (id; P2-02 half 2) | No | Set to null when the account is deleted | 2 |
| greenlight_committee_members.user_id, added_by, created_at | A person's seat on the company's greenlight committee, who gave it and when (P3) | Yes (own seat) | Row deleted with the membership (cascade); `added_by` set null | 3 |
| greenlights.manager_id, created_by | Who manages and who started a project's greenlight pipeline (ids; P3, P5 = A) | No (the company's record) | Set null when the account is deleted | 3 |
| greenlight_intake.fields | The intake form's answers: names of film people typed by the company (producers, director, writers, cast, crew, sales agents, guarantor), budget and financing text; people outside the platform (P3, I4) | Company export | Company decides (not erased with a user) | 3 |
| greenlight_intake.updated_by | Who last changed the intake form (id) | No | Set null when the account is deleted | 3 |
| greenlight_checklist.updated_by | Who last changed a check-list item (id) | No | Set null when the account is deleted | 3 |
| greenlight_approvers.user_id, added_by | A person named an approver of a stage, and who named them (ids) | Yes (own) | Row deleted with the membership (cascade); `added_by` set null | 3 |
| greenlight_votes.user_id, value, created_at, updated_at | A person's vote at a stage and round, and when (P3) | Yes (own votes) | `user_id` set null: the vote stays, shown as "Deleted user" (05-SECURITY) | 3 |
| greenlight_quadrant_scores.user_id, score, note, created_at, updated_at | A person's own score and note on a quadrant (P3 walk D1) | Yes (own) | `user_id` set null: the score stays as "Deleted user" (as votes); note kept (company record) | 3 |
| greenlight_quadrant_documents.added_by | Who attached a document to a quadrant (id) | No | Set null when the account is deleted | 3 |
| greenlight_checklist.note | A note on a check-list item (company content) | No | Kept (company record) | 3 |
| greenlight_notes.author_id, body, edited_at, deleted_by | A note on a pipeline: its author (id), text, when edited, who removed it | Yes (own) | Author shown as "Deleted user" (`author_id` set null); body kept (company record) | 3 |
| greenlight_events.actor_id, note | Who made a decision or moved a step (id), and its note (P3, the decision log) | No | `actor_id` set null (the log's one allowed change); note kept | 3 |
| company_project_formats.created_by | Who added a company's own format (id; C7) | No | Set null when the account is deleted | 2 |
| company_project_genres.created_by | Who added a company's own genre (id; C7) | No | Set null when the account is deleted | 2 |
| distribution_contacts.name, email | A project's cast, crew and other contacts to notify: people outside the platform (P2-05; the rule below). Owner company only (DB-7); the addresses only to those allowed to notify | Company export | Company decides; never on a public page, never in activity or logs | 2 |
| distribution_contacts.created_by, deleted_by | Who added or removed a contact (ids) | No | Set null when the account is deleted | 2 |
| buyers.platform, contact, contact_role, territory, notes | A buyer and its contact: a person outside the platform (P2-04; the rule below) | Company export | Company decides; never on a public page; never logged | 2 |
| buyers.created_by, deleted_by | Who added or removed a buyer (ids) | No | Set null when the account is deleted | 2 |
| pitches.next_step | A pitch's next step and notes: company content that may name the buyer's people (P2-04) | Company export | Company decides | 2 |
| pitches.created_by, deleted_by | Who added or removed a pitch (ids) | No | Set null when the account is deleted | 2 |
| project_share_links.created_by, revoked_by | Who shared a project, and who revoked the link (ids; P2-04) | No | Set null when the account is deleted | 2 |
| showcases.title, note | A showcase's title and note to the client: company content (P2-04) | Company export | Company decides | 2 |
| showcases.created_by, deleted_by | Who made or removed a showcase (ids) | No | Set null when the account is deleted | 2 |
| talent_candidates.name, role, note | A talent shortlist name, the role and a note: people outside the platform (P2-05; the rule below) | Company export | Company decides; never on a public page, never in activity or logs | 2 |
| talent_candidates.created_by, deleted_by | Who added or removed a name (ids) | No | Set null when the account is deleted | 2 |
| prepro_items.name, detail | A pre-production list item: cast and crew may be named people outside the platform (P2-05; the rule below) | Company export | Company decides; never on a public page, never in activity or logs | 2 |
| prepro_items.created_by, deleted_by | Who added or removed an item (ids) | No | Set null when the account is deleted | 2 |
| budget_plans.created_by | Who started a budget plan (id) | No | Set null when the account is deleted | 2 |
| budget_categories.created_by, deleted_by | Who added or removed a department (ids) | No | Set null when the account is deleted | 2 |
| budget_items.created_by, deleted_by | Who added or removed a line (ids) | No | Set null when the account is deleted | 2 |
| writer_profiles.pen_name, representation | The writer's pen name and their agent or manager (free text, may name a person outside the platform) (P4) | Yes | Pen name "Deleted user"; representation cleared | 4 |
| writer_profiles.user_id, status | Whose persona it is; paused or active | Yes | Row kept (paused) until the stories are anonymised | 4 |
| stories.title, logline, tagline, concept, why_now, references_text | The writer's work (P4); published ones are seen by every company's internal people | Yes | Withdrawn and anonymised (text cleared, title "Withdrawn story"); a story under an accepted deal keeps its title and logline as the deal record | 4 |
| stories.withdrawn_by, withdraw_reason | Who withdrew a story (the writer or a platform admin, id) and the admin's reason | Yes (own) | Set null when the admin's account is deleted; the reason kept | 4 |
| story_documents.name | A material's label (P4) | Yes | Rows deleted with their files | 4 |
| user_files.original_name | The uploaded file's own name (P4; user files) | Yes | Row deleted with the file | 4 |
| story_access_requests.requested_by, acknowledged_at | Who asked a writer for the gated materials (account id; shown to the writer by name with the company) and when they accepted the confidentiality note (P4, run 2) | Company export | Set null when the account is deleted | 4 |
| story_interest.user_id | Who first showed the company's interest (id; the writer sees only a count) (P4, run 2) | No | Set null when the account is deleted | 4 |
| offers.created_by | Who made an offer (account id) (P4, run 2) | Company export | Set null when the account is deleted | 4 |
| offers.terms | The current terms (free text labels and values; may name a person) (P4, run 2) | Yes (the writer's own deals); company export | Kept as the deal record | 4 |
| offer_messages.author_id, note, terms | Who wrote each step of a negotiation (account id), its note and its terms (P4, run 2) | Yes (own); company export | Kept as the deal record; the author set null when the account is deleted and shown as "Deleted user" | 4 |
| login_codes.email (sign-up) | A sign-up code is kept by email before any account exists (P4, Q3); only its HMAC, 10 minutes | No | Pruned by `auth:prune` | 4 |
| posts, post_comments | User content | Yes | Deleted | 5 |
| messages.body | Messages | Yes | Replaced with "Message deleted" | 5 |
| crew_profiles.*, crew_availability.*, crew_reels.* | Crew data | Yes | Deleted | 7 |
| applications.applicant_name, files | Applicant data | Yes | Anonymised; files deleted | 6 |
| engagements.talent_name, manager_name, offer | Talent and agents | Company export | Company decides | 6 |

### People outside the platform (P2-04, D-B5)

Buyers' contacts, talent, cast and crew contacts and distribution recipients never signed in and
never agreed to anything with Prodmee. Their data is the **company's content**: the company is the
controller and decides; it is exported with the company and erased with it or at the company's
request. It is **never** shown on a public page (D-A3), **never** written to logs, activity rows
(ids and counts only) or error reports, and never sent to another company (a partner) unless a
ruling for that table says so.

## Reviewed, not personal

Columns of user-linked tables that were reviewed and hold no personal data (ids, flags, technical
timestamps, secrets that are not about the person). The coverage test accepts them; a new column
must be added to one of the two tables.

| Table.column | Why not personal |
|---|---|
| greenlight_committee_members.id, company_id | Identifier, company |
| greenlights.id, company_id, project_id, stage, status, round, dev_loops, submitted_at, sent_at, decided_at, dropped_at_stage, created_at, updated_at | A pipeline's identifier, company, project, stage, outcome, round, loop count and times (P3) |
| greenlight_intake.id, company_id, greenlight_id, documents_provided, completed_at, created_at, updated_at | Identifier, company, pipeline, the documents-provided codes, times |
| greenlight_approvers.id, company_id, greenlight_id, stage, created_at, updated_at | Identifier, company, pipeline, stage, times |
| greenlight_votes.id, company_id, greenlight_id, stage, round | Identifier, company, pipeline, stage, round |
| greenlight_quadrant_scores.id, company_id, greenlight_id, quadrant | Identifier, company, pipeline, quadrant code |
| greenlight_quadrant_documents.id, company_id, greenlight_id, quadrant, project_document_id, created_at, updated_at | Which document is attached to which quadrant |
| greenlight_checklist.id, company_id, greenlight_id, item_no, received, result, created_at, updated_at | Identifier, company, pipeline, item number and its codes, times |
| greenlight_notes.id, company_id, greenlight_id, created_at, updated_at, deleted_at | Identifier, company, pipeline, times |
| greenlight_events.id, company_id, greenlight_id, stage, round, event, tally, created_at | The decision log's codes and counts (yes, no, abstain, pool size): no person |
| users.id, platform_role, status, locale, created_at, updated_at | Identifier, access flags, UI preference, row timestamps. Since P2-01 (walk F8) whether an account is disabled is shown to a company's members on its member list (`accountDisabled`, a marker only: no reason, no date) |
| login_codes.id, created_at, updated_at | Identifier and row timestamps |
| user_second_factors.id, created_at, updated_at | Identifier and row timestamps |
| user_recovery_codes.id, created_at | Identifier and row timestamp |
| personal_access_tokens.id, tokenable_type, token, abilities, expires_at, created_at, updated_at | Identifier, owner type, SHA-256 of the token secret, scopes, expiry, row timestamps |
| companies.id, name, slug, status, logo_file_id, storage_quota_bytes, created_at, updated_at | A company's identifier, name, URL key, status and row timestamps (company data, not a person's) |
| company_user.id, company_id, role, status, created_at, updated_at | Identifier, company, access role and state, row timestamps |
| invitations.id, company_id, role, token_hash, expires_at, revoked_at, created_at, updated_at | Identifier, company, offered role, SHA-256 of the link token, validity, row timestamps |
| profiles.id, created_at, updated_at | Identifier and row timestamps |
| account_activity.id, event, properties, created_at | Identifier, event code, properties validated as codes, ids and numbers only (P1-05 D2), time |
| company_activity.id, company_id, event, subject_type, properties, created_at | Identifier, company, event code, subject kind, validated properties, time |
| platform_activity.id, event, subject_type, properties, created_at | Identifier, event code, subject kind, validated properties, time |
| content_list_options.id, kind, code, builtin, name_en, name_es, position, hidden_at, created_at, updated_at | A format or genre writers choose from: its code, names, order and whether it is hidden; platform vocabulary, not about a person (P4 run 3) |
| company_usage_events.id, company_id, feature, model, conversation_id, document_id, key_source, input_tokens, output_tokens, cache_read_tokens, cache_write_5m_tokens, cache_write_1h_tokens, cost_micros, currency, created_at | A company's AI usage: identifier, company, feature, model, key used (platform or own), token counts, cost, time (P1-06); the document a transcription read (P2-06) |
| sicala_conversation_files.id, company_id, conversation_id, file_id, filed_at, created_at | A chat file's link: identifier, company, conversation, file, when it was filed, time (P2-06) |
| company_ai_conversations.id, company_id, door, title_source, status, last_message_at, created_at, updated_at, deleted_at | Identifier, company, door, how the title was set, state, times |
| company_ai_messages.id, company_id, conversation_id, role, model, stop_reason, created_at | Identifier, company, conversation, message kind, model, stop reason, time |
| company_ai_tool_runs.id, company_id, conversation_id, message_id, tool_use_id, tool, risk, status, reason, error_code, decided_at, executed_at, created_at, updated_at | Identifier, company, conversation and message, the model's call id, tool name, risk, state and reason, error code, times |
| story_access_requests.id, company_id, story_id, status, decided_at, created_at, updated_at | A request's identifier, the asking company, the story, its state and times (P4, run 2) |
| story_interest.id, company_id, story_id, created_at | Which company showed interest in which story, and when (P4, run 2; the writer sees a count) |
| offers.id, company_id, story_id, deal_type, exclusive, term_months, status, frozen_from, frozen_reason, frozen_by_offer_id, accepted_at, project_id, created_at, updated_at | A deal's identifier, company, story, its codes, state, the freeze and the project it became, times (P4, run 2) |
| offer_messages.id, company_id, offer_id, side, kind, reason, created_at | A negotiation step's identifier, company, offer, its codes and time (P4, run 2) |
| projects.story_id | The story a deal project came from (P4, run 2) |
| company_api_keys.id, company_id, provider, key_encrypted, last4, created_at, updated_at | A company's provider key: a secret of the company, encrypted, never returned (last four only); not personal data |
| company_files.id, company_id, collection, checksum, status, rejection_reason, declared_type, declared_bytes, s3_key, mime_type, size_bytes, meta, processed_at, purged_at, deleted_at, created_at, updated_at | A company's file (its logo, a project's cover or document): identifier, company, kind, processing state, sizes, server-built storage key, image dimensions, row timestamps |
| project_documents.id, company_id, project_id, file_id, collection, label, position, added_as_company_id, pinned_at, deleted_at, created_at, updated_at | A document's place on a project: which project, file and collection, its label and order, the partner company that added it (P2-03) |
| projects.cover_file_id | The project's cover image file (P2-03) |
| projects.id, company_id, format, format_option_id, genre, genre_option_id, stage, stage_changed_at, origin, budget_tier, created_at, updated_at, deleted_at | A project's identifier, company, codes and option ids, stage, budget band, row timestamps (P2-01) |
| project_checklist_items.id, company_id, project_id, item_key, done, created_at, updated_at | Identifier, company, project, item code, state, row timestamps |
| project_comments.id, company_id, project_id, created_at, updated_at, deleted_at | Identifier, company, project, row timestamps |
| project_links.id, company_id, project_id, label, url, position, collection, created_at, updated_at, deleted_at | A project's link (a trailer, a bible): company content, not about a person |
| company_project_formats.id, company_id, name, hidden_at, created_at, updated_at | A company's own format: its name and visibility (C7) |
| company_project_genres.id, company_id, name, hidden_at, created_at, updated_at | A company's own genre: its name and visibility (C7) |
| project_members.id, company_id, project_id, created_at, updated_at | Identifier, company, project, row timestamps (P2-02) |
| partner_project_members.id, company_id, partnership_id, created_at, updated_at | Identifier, partner company, partnership, row timestamps (P2-02 half 2) |
| groups.id, company_id, created_at, updated_at, deleted_at | Identifier, company, row timestamps, removal time (CH-008) |
| group_members.id, company_id, group_id, created_at, updated_at | Identifier, company, group, row timestamps (CH-008) |
| project_groups.id, company_id, project_id, group_id, created_at, updated_at | Identifier, company, project, group, row timestamps (CH-008) |
| tasks.id, company_id, project_id, due_on, priority, status, completed_at, due_notice_sent_on, assignee_access_lost_notified_on, created_at, updated_at, deleted_at | Identifier, company, project, the task's dates, priority and status (CH-010) |
| task_comments.id, company_id, task_id, created_at, updated_at, deleted_at | Identifier, company, task, row timestamps (CH-010) |
| task_assignees.id, company_id, task_id, due_notice_sent_on, access_lost_notified_on, created_at | Identifier, company, task, when this person was last told "due tomorrow" and "no longer has access" (CH-011) |
| writer_profiles.id, created_at, updated_at | Identifier, row timestamps (P4) |
| stories.id, writer_id, format, genre, language, production_stage, status, published_at, withdrawn_at, search, created_at, updated_at | Identifier, the writer persona, the story's codes, stage and status, its dates; `search` is generated from the public fields already listed above (P4) |
| events.id, company_id, project_id, type, all_day, starts_on, ends_on, starts_at, ends_at, updated_at, created_at, deleted_at | Identifier, company, project, the event's type and times (CH-010) |
| event_invitees.id, company_id, event_id, created_at, updated_at | Identifier, company, event, row timestamps (CH-010) |
| calendar_feeds.id, company_id, include_tasks, created_at, updated_at | Identifier, company, the person's choice, row timestamps (CH-010) |
| project_companies.id, company_id, project_id, partner_company_id, access, status, ended_by, decided_at, ended_at, created_at, updated_at | A partnership between two companies on a project: who, access, state and when; no person (P2-02 half 2) |
| company_partner_codes.id, company_id, code_hmac, code_encrypted, created_at, updated_at | The company's partner code: an HMAC and an encrypted copy, a credential of the company, not of a person (P2-02 half 2) |
| buyers.id, company_id, created_at, updated_at, deleted_at | Identifiers and row timestamps (P2-04) |
| pitches.id, company_id, project_id, buyer_id, status, last_contact_on, status_changed_at, created_at, updated_at, deleted_at | Identifiers, the pipeline status and its dates (P2-04) |
| project_share_links.id, company_id, project_id, token_hash, token_encrypted, share_documents, expires_at, view_count, last_viewed_at, revoked_at, created_at, updated_at | Identifiers; the token's hash and encrypted copy (a secret about the link, not a person); settings; a view **count** with no data about the viewer (QA8) (P2-04) |
| showcases.id, company_id, token_hash, token_encrypted, share_documents, expires_at, view_count, last_viewed_at, created_at, updated_at, deleted_at | As for share links (P2-04) |
| budget_plans.id, company_id, project_id, currency, created_at, updated_at | A project's budget plan and its currency (P2-05) |
| budget_categories.id, company_id, project_id, plan_id, name, position, linked_list, created_at, updated_at, deleted_at | A budget department: its name, order and linked list (P2-05) |
| budget_items.id, company_id, project_id, category_id, label, budget_minor, spent_minor, position, created_at, updated_at, deleted_at | A budget line: its label and money (P2-05) |
| talent_candidates.id, company_id, project_id, category, status, source, position, added_as_company_id, created_at, updated_at, deleted_at | Identifiers, the shortlist category, status and source (P2-05) |
| prepro_items.id, company_id, project_id, list, cost_minor, position, added_as_company_id, created_at, updated_at, deleted_at | Identifiers, the list, the cost and order (P2-05) |
| distribution_contacts.id, company_id, project_id, audience_group, created_at, updated_at, deleted_at | Identifiers and the contact's group (P2-05) |
| legacy_id_map.id, company_id, legacy_table, legacy_id, new_table, new_id, source_export, created_at | LEGACY-01: the old platform's table and row id and the new row it became (a `users` row's new id is an account id, no other data); the export's date suffix |
