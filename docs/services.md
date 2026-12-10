# Services and vendors

Status: v1.3 · 2026-12-10 (LEGACY-02: production mail is Postmark first or SES; production in the colleague's account) · v1.2 · 2026-11-15 (A14: the Staging phase) · Owner: Claude (CTO)

| Service | Used for | Account / owner | Status | Notes |
|---|---|---|---|---|
| AWS (new account or organization unit) | All infrastructure | Pedram | **Needed by the Staging phase** (before phase 5 at the latest, A14) | Separate from the old platform's environment. Open it **a few weeks before** the Staging phase (account limits, SES) |
| GitHub | Repository, CI | Pedram | Exists (`pedram-kh`) | New repo `prodmee-platform` |
| Anthropic | Sícala, auto-fill, breakdowns | Pedram | Exists | Platform key in Secrets Manager; companies may add their own |
| OpenAI | AI character images | Per company | Phase 6 | Behind `ai.images` |
| Postmark | Production email (first choice, LEGACY-02) | Pedram / the colleague | **Needed before the production rehearsal** | SMTP (`smtp.postmarkapp.com:587`), the server token in the production app secret (typed by a person). Sender domain DKIM and Return-Path in DNS; account approval before sending to any address (about a business day) |
| Production AWS account | Production (ruling R7) | Pedram's colleague | **Before run 2's rehearsal** | The old platform's account; Terraform `infra/terraform/production`; runbook `deploy-cutover.md` |
| AWS SES | Email | Pedram | **Needed by the Staging phase** | Domain identity and DKIM in the new account. Sandbox exit (production access) **takes days**: request it as soon as the account exists. Production access needed before real users (phase 8) |
| Error tracking | Exceptions, frontend errors | Pedram | **Needed by the Staging phase** (decide before it) | Options: Sentry, Bugsnag, CloudWatch only |
| Domain and DNS | Platform domain | Pedram | **Needed by the Staging phase** (staging hostname); production domain M4 | Route 53 |
| IMDb data | Credit import on profiles | — | **Decide in phase 1** | No official free API; may stay manual links |

Each vendor has an interface in the code and a fake for tests (`07-TESTING.md`).
