# Services and vendors

Status: v1 · 2026-11-11 · Owner: Claude (CTO)

| Service | Used for | Account / owner | Status | Notes |
|---|---|---|---|---|
| AWS (new account or organization unit) | All infrastructure | Pedram | To create in phase 0 | Separate from the old platform's environment |
| GitHub | Repository, CI | Pedram | Exists (`pedram-kh`) | New repo `prodmee-platform` |
| Anthropic | Sícala, auto-fill, breakdowns | Pedram | Exists | Platform key in Secrets Manager; companies may add their own |
| OpenAI | AI character images | Per company | Phase 6 | Behind `ai.images` |
| AWS SES | Email | Pedram | To set up in phase 0 | Production access requested before phase 8 |
| Error tracking | Exceptions, frontend errors | Pedram | **Decide in phase 0** | Options: Sentry, Bugsnag, CloudWatch only |
| Domain and DNS | Platform domain | Pedram | **Decide (M4)** | Route 53 |
| IMDb data | Credit import on profiles | — | **Decide in phase 1** | No official free API; may stay manual links |

Each vendor has an interface in the code and a fake for tests (`07-TESTING.md`).
