# Services and vendors

Status: v1.2 · 2026-11-15 (A14: the Staging phase) · Owner: Claude (CTO)

| Service | Used for | Account / owner | Status | Notes |
|---|---|---|---|---|
| AWS (new account or organization unit) | All infrastructure | Pedram | **Needed by the Staging phase** (before phase 5 at the latest, A14) | Separate from the old platform's environment. Open it **a few weeks before** the Staging phase (account limits, SES) |
| GitHub | Repository, CI | Pedram | Exists (`pedram-kh`) | New repo `prodmee-platform` |
| Anthropic | Sícala, auto-fill, breakdowns | Pedram | Exists | Platform key in Secrets Manager; companies may add their own |
| OpenAI | AI character images | Per company | Phase 6 | Behind `ai.images` |
| AWS SES | Email | Pedram | **Needed by the Staging phase** | Domain identity and DKIM in the new account. Sandbox exit (production access) **takes days**: request it as soon as the account exists. Production access needed before real users (phase 8) |
| Error tracking | Exceptions, frontend errors | Pedram | **Needed by the Staging phase** (decide before it) | Options: Sentry, Bugsnag, CloudWatch only |
| Domain and DNS | Platform domain | Pedram | **Needed by the Staging phase** (staging hostname); production domain M4 | Route 53 |
| IMDb data | Credit import on profiles | — | **Decide in phase 1** | No official free API; may stay manual links |

Each vendor has an interface in the code and a fake for tests (`07-TESTING.md`).
