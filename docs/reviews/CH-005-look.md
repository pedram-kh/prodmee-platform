# CH-005 — Pedram's look

**Moved (R5, 2026-11-27):** not done locally. L1–L5 are walked on staging at the end of S-03, with the
fixed code set in Secrets Manager instead of `api/.env` (L5 there: the value removed from the secret and
the services restarted).

Your environment runs this branch: http://localhost:5180 (web), http://localhost:8010 (API), Horizon,
and Mailpit at http://localhost:8030. Claude Code wrote nothing to your dev database or `api/.env`.

**Before you start:** add one line to `api/.env`, with a six-digit code you choose (not one digit
repeated, not a run like 123456). Keep it to yourself. Then restart the API and Horizon (the Terminal
tab commands are in the report).

```
AUTH_FIXED_CODE=<your six digits>
```

| # | Step | What to look at | Result |
|---|---|---|---|
| L1 | Open http://localhost:5180/login, desktop, English; then switch to Spanish | The "Staging" notice above the form (EN and ES); the rest of the page unchanged | |
| L2 | Sign in as one of your people who is **not** a platform admin: email, Send me a code, then type **your fixed code** (not the one in Mailpit) | You are signed in. Optional: Profile → recent sign-ins shows it | |
| L3 | Sign out; request a code again; type a wrong code | "That code didn't work" | |
| L4 | Sign in as your **platform admin** with the fixed code | Refused ("That code didn't work"); the code from Mailpit works; the console still asks for the authenticator code, and the fixed code is refused there | |
| L5 | Remove the line from `api/.env`, restart the API and Horizon, reload the sign-in page | No "Staging" notice; the fixed code is refused (a code from Mailpit works) | |
| L6 | (Optional) Put a weak value, such as 111111, in the line and restart the API | The API refuses to start, with a message that does not show the value; remove the line again | |
