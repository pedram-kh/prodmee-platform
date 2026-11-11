# Feature flags

Status: v1 · 2026-11-11 · Owner: Claude (CTO)

Every flag, what it gates, its default, and how to turn it on. Flags are Laravel Pennant, stored in the
database. Turning a flag on in staging or production is logged in `deploy-log.md` with a read-back.

| Flag | Gates | Default | Off-state behaviour | How to turn on | Phase |
|---|---|---|---|---|---|
| `mail.outbound` | All outbound email except login codes | Off | Mail is rendered and logged, not sent | Admin console + read-back of a test send | 1 |
| `signup.open` | Writer and crew self sign-up | Off | Invitation only | Admin console | 4 / 7 |
| `sicala.enabled` | Sícala per company | On | Panel hidden | Company settings | 1 |
| `ai.images` | AI character images (OpenAI) | Off | Button hidden | Company setting + key present | 6 |
| `realtime` | Reverb websockets | Off | Polling | Env + flag after Reverb service is healthy | 5 |
| `mail.notify_cast_crew` | Bulk "notify cast and crew" email | Off | Opens a mail draft instead | Admin console | 2 |
