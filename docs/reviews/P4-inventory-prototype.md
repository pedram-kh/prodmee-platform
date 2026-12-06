# P4 inventory I1: the writer door and the marketplace in the two prototypes

Read-only inventory, 2026-12-06. Files read in `/Users/pedram/Desktop/PROJECT/Gullio/prodmee-ch008/docs/reference/`:

- **N** = NEWER `prodmee-6doors_vJul23hh.html` (7,431 lines)
- **O** = OLDER `prodmee-slate-content-crew-ep_vJul23l.html` (6,776 lines)

Cites are `N<line>` or `O<line>`. Long lines are embedded apps (EP, Crew, Casting Director, Talent,
Managers) at N1254, N1423, N5449, N5641, N5642, N6053, N6054. They are outside this scope and were not read.

**Main finding.** The marketplace and writer-door code is the same in both files. The "PRODMEE
CONTENT" module is O4329–O5033 and N4678–N5382. A line diff of the two ranges finds its first
difference at the door gate's subtitle (O5033 / N5382). Everything before that is identical. In this
module, O line = N line − 349. The two Sícala prompts, the profile page, the feed identity and the
init block are identical too. So everything below holds for both files, and the line pairs are given
as `N… / O…`.

---

## 1. Where the module lives

| Part | N | O |
|---|---|---|
| Module header ("one platform, two doors"; shared `state.writers`, `state.stories`, `state.contentOffers`) | N4678–4682 | O4329–4333 |
| Shared constants: `PROD_STAGES`, `DEAL_TYPES`, lookups | N4691–4711 | O4342–4362 |
| Seed: writers, stories, offers | N4716–4784 | O4367–4435 |
| Meters, materials, thread message | N4787–4799 | O4438–4450 |
| Deal → Slate project | N4802–4820 | O4453–4471 |
| Producer side (Content inside Slate) | N4822–5069 | O4473–4720 |
| Writer door | N5071–5290 | O4722–4941 |
| Sícala, writer mode | N5292–5373 | O4943–5024 |
| Door gate and door switch | N5375–5441 | O5026–5060 |
| Slate nav item "Content" | N1598–1599 | O1516–1517 |
| Producer Sícala: content paragraph, context, actions | N3160, N3196, N3213–3225 | O2836, O2870, O2887–2899 |
| Profile page (writer variant) | N6143–6345 | O5560–5720 |
| Feed identity per door | N5819–5823 | O5195–5199 |
| Init: seed content, `currentWriterId = 'wr1'` | N7392–7404 | O6737–6749 |

---

## 2. Content types and fields (as the newer file shows them)

### 2.1 Content types

The prototype has **no separate "content type" field**. The kind of content is the first half of the
**Format** string, `"<kind> · <sub-genre>"`.

- The door gate copy says: "Submit your content — stories, docs, realities, formats —" (N5392–5393 / O5042–5043).
- The Submit form's Format list has 11 values (N5192 / O4843):
  `Series · Drama`, `Series · Dark comedy`, `Series · Sci-fi thriller`, `Film · Drama`,
  `Film · Thriller`, `Film · Coming of age`, `Vertical · Romance`, `Docuseries · True crime`,
  `Documentary · Feature`, `Reality · Competition`, `Reality · Factual entertainment`.
- So the kinds are Series, Film, Vertical, Docuseries, Documentary, Reality. "Docs" in the gate
  copy means documentaries, and "realities" means reality shows. **"Formats" (a format to license)
  appears only in the gate copy. No kind, field or flow for it exists.**
- The seed also has `Series · Medical drama` and `Series · Horror anthology` (N4750, N4768), which are not in the Submit list.
- The producer's Format filter uses only the part before `·` (N4857, N4863).
- The UI word is "content" everywhere ("My content", "Submit content", "Publish content"). The code says "story" and "stories".

### 2.2 Story fields

Seed shape (N4726–4731) and Submit (N5198–5204, N5215–5218):

| Field (code) | Label | Input | Rule in the prototype |
|---|---|---|---|
| `title` | Title | text | Required. The only check: "Add a title first" (N5214) |
| `format` | Format | select, 11 values | Default `Series · Drama` |
| `genre` | Genre | free text ("e.g. Crime, Drama") | Default `Drama` |
| `logline` | Logline | textarea | Default `—` |
| `tagline` | Tagline (optional) | text | Defaults to the logline (N5217) |
| `concept` | Concept | textarea | Default `—` |
| `whyNow` | Why now | textarea | Default `—` |
| `references` | References | text ("e.g. Ozark, Fleabag") | Default `—` |
| `language` | Language | free text | Default `Spanish` |
| `prod` | Production status | select of `PROD_STAGES` with % | Default `concept` |
| `status` | (not editable) | — | `available` on publish (N5216) |
| `interested` | (not editable) | — | 0 on publish; a plain counter |
| `docs[]` | Materials | list | see 2.4 |
| `requests[]`, `grants[]` | — | — | access, see 3.4 |
| `writerId` | — | — | `state.currentWriterId` |

### 2.3 Production stages (`PROD_STAGES`, N4691–4697)

| Key | Label | % | Video added automatically |
|---|---|---|---|
| `concept` | Concept | 12 | — |
| `script` | Script ready | 26 | — |
| `packaged` | Packaged | 44 | — |
| `proof` | Proof of concept | 58 | "Teaser / proof reel", **public** |
| `pilot` | Pilot shot | 72 | "Pilot episode", gated |
| `partial` | Partially shot | 85 | "Selected scenes", gated |
| `completed` | Completed | 100 | "Full screener", gated |

`ensureVideoDoc` (N4793) puts that video row after the deck whenever a story is opened. The
completion meter (N4787–4791) colours the bar by the % (85 or more, 50 or more, otherwise).

### 2.4 Materials (documents)

- A row is `{id, name, kind, meta, vis}` (N4731). It has **no file**: no upload, download or viewer anywhere.
- Kinds in the seed: One-pager, Deck, Bible, Script, Treatment, Sample, Video. `docIcon` also knows `Sizzle` (N4792).
- `vis` is `public` or `gated`.
- Submit starts with "One-pager" (public) and "Pitch deck" (public) (N5190).
- "+ Add material" adds "New document", kind Treatment, gated (N5207). The kind cannot be changed. The
  name can be renamed inline. Each row has a Public/Gated toggle and a Remove button (N5194).
- `meta` is set on publish: `MP4` for Video, otherwise `PDF` (N5218).

### 2.5 Story statuses

`available`, `negotiating`, `optioned` (seed, N4870, N5340). There is no `draft` and no `withdrawn`.
Labels: producer filter "Available / In negotiation / Under option" (N4870). Card pills, producer
side (N4879–4886): Under option, Deal active, Your offer in play, In negotiation, Available. Card
pills, writer side (N5133–5138): Under option, "n offers in", In negotiation, Available.

### 2.6 Seed data

- 6 writers `{id, name, role}` (N4717–4724).
- 8 stories (N4726–4773), all in Spanish, covering every production stage.
- 2 offers (N4775–4782):
  - `o1`: from Ítaca Films (`companyId 'co1'`, `byUserId 'm1'`), option, exclusive, 12 months.
  - `o2`: from "Marea Alta Films" with `companyId: null`, a company that is not on the platform. Shopping deal, exclusive, 9 months.

---

## 3. Producer side: the marketplace inside the Slate door

### 3.1 Navigation

- Slate sidebar item **Content** with an orange badge. The badge counts offers whose status is
  `sent`, meaning the writer countered (N1598–1599, N4831).
- The whole nav, Content included, is hidden for `external` users (N1593).

### 3.2 Content page (top bar N4841–4849)

- Title "Content", pill "Marketplace".
- Tabs **Discover** and **My offers · n**.
- A chip "n counter(s) to answer".

### 3.3 Discover (N4853–4899)

- **Search** over title, logline, genre, format and the writer's name. The match is a substring (N4856).
- Filters: **All formats** (the top-level kind), **All genres**, **Any status** (Available, In negotiation, Under option) (N4866–4871).
- Story card (N4887–4899):
  - status pill
  - format
  - title
  - writer's name
  - logline
  - compact completion meter (bar, %, label)
  - "👁 n interested"
  - **Open**
- Empty state: "No content matches" (N4876).

### 3.4 Story page, producer view (modal, N4921–4943)

- Header: "format · genre · language" and the title.
- Writer's name and role; "n producers interested".
- **Lock banner** when the story is `optioned` and the deal is not this company's: "currently under
  option with another producer. It reopens if the option lapses." (N4925, N4934).
- Tagline, Logline, Concept, Why now, References.
- Production status: big meter and "label — n% complete".
- **Materials** (N4900–4913). Each row shows an icon (a lock if gated and locked), name, "kind · meta", and one of:
  - **Public**
  - **Unlocked**: granted, or a deal is active
  - **Requested**
  - a **Request access** button

  Note: "Gated materials unlock when the writer grants your request or a deal goes active."
- Footer: Close, plus one of **Make an offer** / **View your offer** / **Open deal**. Make an offer is hidden while another company holds the option (N4926–4928).

**Request access** (`ctRequestAccess`, N4914–4920):

- It needs an acting company ("Select a company first to request access").
- One request per company per story. It records `{companyId, name, ts}`.
- It adds 1 to `interested`.
- Toast: "Access requested — the writer decides".
- The button sits on one gated row, but the request and the grant cover the **whole story**, not that document.

**Unlocked** (`ctUnlocked`, N4834–4838): the company is in `story.grants`, or it has an accepted offer on the story.

### 3.5 Make an offer (modal, N4946–4972)

- Sub-heading "Offer · <company>"; heading "Make an offer — <title>".
- **Deal type**: 6 cards, each with an icon, a label and a description. Default `option`.
- **Exclusive**: "Yes — locks the content to you" (default) or "No".
- **Window (months)**: number, default 12, min 1, max 36.
- **Terms**: rows of Term + Value, two empty rows to start. Placeholders "e.g. Option fee" and "e.g. $6,000 / 12 mo". "+ Add term".
- **Message to the writer**: placeholder "Why you, why this content".
- Banner: "The offer opens a deal room with the writer. If they accept, the content moves into your
  slate automatically. Signature and payment happen outside Prodmee."
- Buttons: ← Back, **Send offer**.

**The six deal types** (`DEAL_TYPES`, N4698–4705 / O4349–4356):

| id | Label | Description shown |
|---|---|---|
| `option` | Option | Pay a fee to hold exclusive rights for a window, with a set purchase price. |
| `buyout` | Buyout | Buy the rights outright, one payment. |
| `shopping` | Shopping deal | Take it to buyers for a window; payment only if it sells. |
| `development` | Development | Fund development with the writer attached. |
| `commission` | Writing fee | Commission the writer for paid work on the material. |
| `partnership` | Profit-share | Partner with the writer on a revenue split. |

The prototype ids `commission` and `partnership` are `writing_fee` and `profit_share` in 03-DATA-MODEL §9.

**Send** (`sendCtOffer`, N4973–4990):

- An acting company is required ("offers are made in a company's name").
- At least one complete term ("Add at least one term").
- The exclusivity is added as a term: `Exclusivity: Yes · n mo` or `No`.
- The offer is stored as `{storyId, from: company name, companyId, byUserId, type, excl, months, status: 'needs_reply', thread:[first message]}`.
- The story goes `available` → `negotiating`, and `interested` goes up by 1.
- There is no server-side duplicate check. The UI shows "View your offer" instead when this company already has an open or accepted offer (`ctMyOfferOn`, N4833).

### 3.6 My offers (N4993–5010)

- Rows show: title, "writer: <name>", the deal type, and a status pill. Pills: Awaiting writer (`needs_reply`), Counter received (`sent`), Deal active, Withdrawn, Declined.
- Sorted: counters first, then awaiting, accepted, withdrawn, declined.
- Empty state: "No offers yet".

### 3.7 Producer deal room (N5011–5059)

- Header "Deal room · <type>" and the title.
- The story's format, genre and writer; the company; the type.
- **Conversation**: the thread (`threadMsg`, N4795–4799). Each message shows who sent it, a deal-type tag, "ago", the list of terms and the note in quotes.
- Banners:
  - Exclusive, not yet accepted: "if the writer accepts, the content locks to <company> for n months".
  - Accepted: "Deal active — «title» is in your slate as a development project".
- **Withdraw offer**, while the offer is `needs_reply` or `sent`. It uses a browser `confirm()`. The
  offer becomes `withdrawn`. The story goes back to `available` if no other offer on it is open (N5052–5059).
- **Respond to counter** (only while `sent`) opens a form: Message, Key term, Your number. **Send
  revised offer** adds a producer message (one term at most) and sets the status to `needs_reply` (N5043–5051).
- **Open project** once accepted (N5038).
- The producer **cannot accept** a writer's counter and cannot decline it. It can only revise or withdraw. Only the writer accepts.

### 3.8 Deal → Slate project (`ctCreateProjectFromDeal`, N4801–4820)

The writer's accept calls it.

- It does nothing if the offer has no `companyId`. So an offer from a company outside the platform gets no project.
- It is idempotent through `o.projectId`.
- The project is created with:

| Project field | Value |
|---|---|
| Company | `o.companyId` |
| Title, logline, genre, language, tagline, concept, why now, references | Copied from the story |
| Format | The part of the story's format before `·` |
| Stage | `desarrollo` (development) |
| Origin | `content` |
| Budget tier | Fixed `'$1–3M'` |
| Members | `[byUserId]` if that member exists, otherwise the company's first admin |
| Notes | "From Prodmee Content · deal with <writer> (<type label>)." |
| Participants | "<writer> — writer / creator" |
| `storyId` | `s.id` |

### 3.9 Producer Sícala (marketplace)

- The system prompt has a paragraph CONTENT MARKETPLACE (N3160 / O2836). Sícala may only
  **navigate**: `open_content` and `open_market_story {title}`. "You cannot send or accept offers
  yourself — guide the user to the story page and the Make an offer button."
- The context's `content_market` (N3196 → `ctAssistantContext`, N5062–5069) holds:
  - every story: title, writer, format, genre, status, completion, interested, logline, `my_offer`
  - `my_offers`: story, type, status, exclusive, months
  - a note explaining the offer statuses
- The actions run in N3213–3225.

---

## 4. Writer side: the Content door

### 4.1 Door gate and switch (N5378–5441)

- Card "CONTENT · Writer door": "Submit your content — stories, docs, realities, formats — and control
  which materials are public or gated, and answer producers' offers — the other side of the same deals."
- Anyone can choose any door. There is no persona check (`chooseDoor`, N5418).
- The door is saved in `state.door`.
- Switching shows a toast "Writer door — Prodmee Content" (N5440).

### 4.2 Sidebar (N5082–5104)

- Avatar, name, "<role> · Writer"; clicking opens My profile.
- Menu: **Feed**, **My content**, **Offers** (orange badge = offers that need my reply), **Messages** (unread badge), **My profile**.
- Sícala chat button.
- "Switch to Slate — producer door" and "Switch to Crew — crew door".
- Footer "CONTENT · WRITER DOOR · LOCAL DATA".

### 4.3 My content (N5130–5154)

- Top bar button **Submit content**.
- Grid of the writer's stories. Each card: status pill, format, title, logline, meter, interested, Open.
- Empty state: "No content yet — Submit your first piece of content to start getting discovered".

### 4.4 Story page, writer view (modal, N5169–5187)

- Offers banner: "You have n offer(s) waiting on this content. Review in Offers →".
- The same creative fields as the producer view, plus "n producers interested".
- **Materials · you control visibility** (N5155–5166): each row has a Public/Gated toggle (`wToggleVis`, N5167).
- **Access requests · n**: each row reads "<company> wants your gated materials" with a **Grant** button (`wGrantAccess`, N5168).
- Note: "Every submission keeps a timestamped record in your name."
- Footer: Close, and Review offers when there are offers.
- **The fields cannot be edited here.** Withdraw, delete and unpublish do not exist.

### 4.5 Submit content (N5189–5224)

- Banner: "Publishing lists your content to producers on the Slate door. They see your public
  materials; gated ones stay locked until you allow them. You keep a timestamped record of everything you submit."
- Fields as in 2.2; materials as in 2.4.
- **Publish content**: one step. There is no draft and no review. The story is added to the top of the list.
- Toast "«title» published — producers can now discover it in Slate".

### 4.6 Offers (N5226–5237)

- Rows: title, "from <company>", deal type, status pill. Pills: Needs your reply (`needs_reply`), Awaiting producer (`sent`), Accepted, Withdrawn, Declined.
- Sorted with "needs reply" first.
- Empty state: "When a producer makes an offer on your content, it lands here".

### 4.7 Writer offer room (N5238–5290)

- Heading: "Respond to offer" or "Offer". The thread.
- Exclusive banner: "If you accept, your content is locked to <company> for n months and other offers
  pause. If it lapses, it reopens to everyone." (N5257).
- Banner: "Accepting agrees the terms and starts the deal — it moves the project into the producer's
  slate. Signature and any payment happen outside Prodmee." (N5259).
- Actions appear only while the offer is `needs_reply` **and** the last message is the producer's (N5245):
  - **Decline** (`declineWOffer`, N5279): `declined`. The story goes back to `available` if no other offer is open.
  - **Counter**: a form with "What would you change?", Key term and Your number. **Send counter** adds a writer message (one term at most) and sets the status to `sent` (N5280–5290).
  - **Accept** (`acceptWOffer`, N5269–5278):
    1. The offer becomes `accepted`, and the story becomes `optioned`.
    2. **If this offer is exclusive**, every other offer on the story that is `needs_reply` or `sent` becomes **`declined`** (N5272).
    3. A writer message "Accepted. Let's make it." with the term Status: Accepted.
    4. The project is created (3.8).
    5. Toast "Deal accepted — «title» is now under <company> and in their slate".
- The writer cannot withdraw. Neither side can send a plain message without terms; every message carries the offer's type.

### 4.8 My profile, writer variant (N6143–6345)

- Uses the shared profile page. The identity is the writer record itself (`_pfIdentity`, N6144–6146), not a member.
- Labels: "PRODMEE CONTENT PROFILE", "Your calling card for producers discovering your content." (N6251–6253).
- Stats: Credits, **Content published**, **Offers received** (N6230–6234).
- Sections: Selected credits; Specialties ("e.g. Limited series, True crime, Bilingual writing").
- Edit form (N6284–6345):
  - name, photo
  - up to 5 roles ("Screenwriter, Showrunner, Creator")
  - availability
  - up to 6 languages, up to 3 locations
  - specialties
  - links: IMDb, Instagram, LinkedIn, Facebook
  - credits
- Saved by `saveMyProfile` (N6202–6217).

### 4.9 Feed and messages in the writer door

- Feed posts as the writer, branch `stories` (`feedIdentity`, N5819–5823). There is a seed post by a screenwriter (N5792).
- Messages: direct messages (N5112–5115).
- Both are phase 5 (social). Publishing a story writes no feed post.

### 4.10 Onboarding

**None.** The writer is a seeded record and `state.currentWriterId` is fixed to `'wr1'` (N7398). There is no
sign-up, no persona creation, no pen name and no representation field. Choosing the Writer door at
the gate is the whole "onboarding".

---

## 5. Sícala in the writer door (N5292–5373)

- **System prompt** `ASST_SYS_WRITER` (N5293–5320):
  - "You are the WRITER's ally, not the producer's."
  - Its jobs:
    - sharpen loglines, taglines, concepts and "why now"
    - explain deal terms honestly, "including what a term costs them"
    - help judge and answer offers
    - advise on public versus gated materials
  - Its rules:
    - reply in the user's language
    - be concise
    - "You give perspective, not legal advice" (send real legal or money questions to a lawyer or agent)
    - never invent terms that are not in an offer
    - never call a deal good or bad without saying why
  - The reply is JSON: `{"reply", "actions"}`.
- **Context** (`buildWriterContext`, N5322–5341):
  - the writer's name and role
  - each of their stories: all creative fields, status, interested, production stage and %, materials (name, kind, visibility), the names of open access requests
  - each offer on their stories: story, from, type, exclusive, months, status, the thread (side, terms, note)
- **Actions** (`execWriterActions`, N5343–5373):

| Action | Effect in the prototype |
|---|---|
| `open_story {title}` | Opens the story |
| `open_offers` | Opens Offers |
| `open_offer {title}` | Opens the first offer on that story |
| `set_visibility {title, doc, vis}` | **Applies at once**: a document's public or gated setting |
| `set_field {title, field, value}` | **Applies at once**: `logline`, `tagline`, `concept` or `whyNow`. The prompt tells it to propose a rewrite in the reply AND apply it (N5319) |
| `prefill_counter {title, note, term, value}` | Opens the counter form on the open offer, filled in. The writer sends it |

- Sícala can find only the writer's own stories (`findW`, N5345). It cannot accept, decline, counter or grant.
- Chats are saved per writer (`sicalaChatKey` `'w:'+writerId`, N3066).
- The call goes from the browser straight to Anthropic, `max_tokens 1000`, with the key from the settings (N3634–3640).

---

## 6. Offer statuses, and what "frozen" means in the prototype's code

| Prototype status | Meaning (N5067) | 03-DATA-MODEL §9 |
|---|---|---|
| `needs_reply` | Awaiting the writer | `awaiting_writer` |
| `sent` | The writer countered; the producer answers | `awaiting_producer` |
| `accepted` | Deal active, project created | `accepted` |
| `declined` | Writer declined, **or closed by another exclusive accept** | `declined` (and `frozen`) |
| `withdrawn` | Producer withdrew | `withdrawn` |
| — | — | `draft` (not in the prototype) |

**"Frozen" does not exist in the prototype's code.** No status, word or variable is called `frozen`,
`freeze` or `paused`. These are the only behaviours:

1. When an **exclusive** offer is accepted, every other offer on that story that is open (`needs_reply`
   or `sent`) is set to **`declined`** (N5272). It is not paused, and it can never come back.
2. The copy promises more. "other offers pause. If it lapses, it reopens to everyone" (N5257). "It
   reopens if the option lapses" (N4934). **No code reopens anything.** The term (`months`) is never
   counted down, and `optioned` never returns to `available`.
3. When a **non-exclusive** offer is accepted, the story still becomes `optioned` (N5271). The other
   open offers stay open. New offers are blocked for other companies, because the button is hidden while the story is `optioned` (N4925–4928).
4. The data model's `frozen` ("when another exclusive deal on the same story is accepted", 03-DATA-MODEL
   §9) is the planned version of point 1. In it, the competing offers are kept and marked, not declined.

---

## 7. Differences between the two files

For this scope the code is identical (see "Main finding"). The differences are around it:

| # | Where | Older (O) | Newer (N) | Effect on phase 4 |
|---|---|---|---|---|
| D1 | Door gate subtitle | "One platform · three doors" (O5033) | "One platform · six doors" (N5382) | None in code. The Writer card text is identical (O5040–5044, N5390–5394). `web/src/i18n/en.json:228` still says "three doors" |
| D2 | Door gate cards | Slate, Writer, Crew (O5035–5050) | Adds Casting Director, Talent, Managers & Agents (N5400–5414) | Not in scope |
| D3 | `chooseDoor` / `switchDoor` | Only crew is special (O5052–5060) | Also opens and closes the three new door apps (N5418–5441) | None for the writer door |
| D4 | Producer door | No Tasks or Calendar | Tasks and Calendar (N1834ff); built in CH-010 | Content stays a separate Slate nav item (N1598) in both |
| D5 | Casting Director door feed | — | `cdFeedForDoor` labels branch `stories` as "Writer" (N5551–5555) | Writer posts reach another door's feed (phase 5) |
| D6 | Offsets | — | +349 lines inside the content module; +82 at the Slate nav; +324 at the producer Sícala prompt | Cite both |

We follow the newer file. On the writer door and the marketplace it agrees line for line with the older one.

---

## 8. Undefined or contradictory (the single-user demo's shortcuts)

| # | Area | What the prototype does | Why it is undefined for the real platform |
|---|---|---|---|
| U1 | Storage | One state object in `window.storage` or memory, key `prodmee_slate_v1` (N1483–1487). Every "save" writes the whole state | No server, no concurrency, no history |
| U2 | Accounts | Writers (`state.writers`) and members (`state.members`) are different people. The writer is fixed to `wr1` (N7398). Anyone opens any door at the gate | Architecture §7 says one account with personas. Nothing in the prototype says who may be a writer, how they sign up, or how a producer who also writes switches |
| U3 | Onboarding | None (4.10) | `writer_profiles` (pen_name, representation, status) has no prototype screen |
| U4 | Interest | `interested` is a seeded number. It goes up on an access request (N4918) and on an offer (N4987), and never goes down. There is no "I'm interested" action and no list of who | `story_interest` (03 §9) has one row per company and user; the action and its count rule are undefined |
| U5 | Access | Per company and per **story**: one request grants all gated materials. The writer can only **Grant**: no decline, revoke or expiry. The request records the company, not the person | 03 §9 has `document_id?`, `declined`, `expires_at?`, `requested_by` |
| U6 | Materials | No files: names and kinds only. "Unlocked" changes a label, nothing opens. The video row is added from the stage (N4793) | Upload, storage, download and viewing are undefined; the kind list differs from 03's `kind` |
| U7 | Story life cycle | No draft, edit, withdraw, delete or unpublish. Only Sícala's `set_field` changes text after publishing | 03 has `draft` and `withdrawn`; 4.4 shows the writer cannot edit |
| U8 | Terms | Free label/value text ("$6,000 / 12 mo"). No amounts, currency or structure. Exclusivity is also a term. A counter or revision carries one term. The deal type cannot change in the thread | 03 has `terms jsonb` "label/value pairs per deal type"; per-type fields are not defined |
| U9 | Who answers | Only the writer accepts. The producer cannot accept or decline a counter, only revise or withdraw. The writer cannot withdraw. There is no plain message | 03 has `kind` `message` and `accept`/`decline` with a `side`. Who may accept a counter is undefined |
| U10 | Frozen | Competing offers are declined, not frozen. The term is never counted. `optioned` never lapses (section 6) | 03 has `frozen` and `term_months`; the lapse rule and unfreezing are undefined |
| U11 | Non-exclusive accept | The story still becomes `optioned` and other offers stay open (N5271) | Contradicts "Exclusive: No" |
| U12 | Permissions, producer | Any non-external member of the acting company can request access, make offers and withdraw any of the company's offers. No role check. The platform admin in "All companies" view is refused for lack of a company (N4916, N4950) | Which company roles may offer, accept a deal or withdraw is undefined |
| U13 | One offer per company | Enforced only by hiding the button (N4833, N4926) | A server rule is needed |
| U14 | Off-platform companies | Seed offer `o2` has `companyId: null`, so no project is created (N4803) | Not possible with offers in scope C |
| U15 | Project from a deal | Fixed tier `$1–3M`, stage development, the creator or the first admin as member, no format mapping beyond the split on `·` (N4807–4817) | The Slate's format codes are fixed (`config/prodmee/slate.php:16`); story formats are free strings |
| U16 | Notifications | Toasts only. The other side is never notified | No offer or access events in the prototype |
| U17 | Money and signature | "Signature and payment happen outside Prodmee" (N4968, N5259) | Consistent with "payments between producers and writers" not being planned (PHASES "What is not planned yet") |
| U18 | Sícala writes | `set_field` and `set_visibility` apply at once, with no confirmation (N5352–5360) | Architecture §9 requires proposals the person confirms |
| U19 | Sícala key and model | Browser calls Anthropic with a stored key, `max_tokens 1000` (N3636) | Writers have no company; who pays and which cap applies is undefined |
| U20 | Visibility of stories | Every story is visible to every company | Matches 03 Q3's default; nothing per company |
| U21 | Statuses naming | `sent` means "the writer countered" and `needs_reply` means "awaiting writer" on both sides | Rename to 03's `awaiting_*` |
| U22 | "Formats" content | Named in the gate copy only (N5392) | Whether a format to license is a content kind is undefined |
| U23 | Writer profile | Separate from the producer's identity (N6144–6146). Producers never open a writer's profile from a story | A profile link from the story page is undefined |
