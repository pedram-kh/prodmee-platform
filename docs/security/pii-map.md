# Personal-data map

Status: v1 · 2026-11-11 · Owner: Claude (CTO)

Every column that holds personal data, and what export and erasure do with it. A test fails when a
user-linked column is added without a row here (`STANDARDS.md` §5.5). Rows are added by the chunk that
creates the column; planned columns are listed from `03-DATA-MODEL.md`.

| Table.column | Data | Export | Erasure | Phase |
|---|---|---|---|---|
| users.email | Email | Yes | Replaced with `deleted+<id>@invalid` | 1 |
| users.name | Name | Yes | "Deleted user" | 1 |
| profiles.display_name, headline, bio | Profile text | Yes | Cleared | 1 |
| profiles.photo_file_id | Photo | Yes (file) | File deleted | 1 |
| profiles.links, languages, skills | Profile data | Yes | Cleared | 1 |
| profile_locations.* | City, country | Yes | Rows deleted | 1 |
| profile_credits.* | Work history | Yes | Rows deleted | 1 |
| login_codes.email | Email | No | Rows deleted | 1 |
| invitations.email | Email | No | Replaced as users.email | 1 |
| activity_log.actor_id, properties | Actions | Yes (own) | Actor kept as id, properties scrubbed of names | 1 |
| ai_messages.content | Chat content | Yes | Conversations deleted | 1 |
| project_comments.author_name, body | Comments | Yes (own) | Author "Deleted user"; body kept (company record) | 2 |
| distribution_contacts.name, email | Third-party contacts | Company export | Company decides | 2 |
| buyers.contact | Third-party contact | Company export | Company decides | 2 |
| talent_shortlist.name, note | Third-party names | Company export | Company decides | 2 |
| writer_profiles.*, stories.* | Writer data and works | Yes | Stories withdrawn and anonymised; deals kept with "Deleted user" | 4 |
| offer_messages.note | Negotiation text | Yes (own) | Kept (contract record) | 4 |
| posts, post_comments | User content | Yes | Deleted | 5 |
| messages.body | Messages | Yes | Replaced with "Message deleted" | 5 |
| crew_profiles.*, crew_availability.*, crew_reels.* | Crew data | Yes | Deleted | 7 |
| applications.applicant_name, files | Applicant data | Yes | Anonymised; files deleted | 6 |
| engagements.talent_name, manager_name, offer | Talent and agents | Company export | Company decides | 6 |
