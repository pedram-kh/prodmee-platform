# CH-006 — Sícala replies longer than 30 seconds were cut (TD-037)

Status: Landed (deployed `d55cd7a`, TD-037 closed) · Branch `chunk/ch-006-sicala-time-limit` from `main` = `597305d` · Mode A · Pedram's
prompt "STAGING — CH-006" is the cleared plan · On `main`.

PROD-DATA RISK: NONE. One request's time limit; no data changes.

## What we are building and why

Staging's measurement (S-03) showed a long Sícala reply cut at 30 s: PHP's web limit (the API's log:
`Maximum execution time of 30 seconds exceeded`). A Sícala stream is one long request, so any reply
longer than 30 s died. This lets that one request run longer, ends a turn cleanly when it is really
too long, and adds the check that would have caught it.

Prototype coverage: not in the prototype (a server limit). The person sees one new message (EN, ES).

## What shipped

- **The limit (item 1).** `prodmee.sicala.stream_seconds` = **240**: the turn stops itself after 240 s;
  PHP's limit for the stream's own request is **270 s** (240 + 30 to save and close). Why 240: a
  4,096-token reply takes about a minute and a turn may make up to six model calls with tools between;
  240 s holds a thread (one of the four the api task has) at most 4½ minutes. The total may exceed the
  load balancer's 120 s idle timeout: that timeout counts **silent** time only, and the stream is never
  silent that long (item 2). Every other request keeps PHP's 30 s; where no limit exists (the CLI) the
  stream leaves it unlimited (`SicalaStream::timeLimit()`; tests prove both).
- **Silent gaps (item 2).** While the model answers, every Anthropic event (its own pings, thinking,
  text, tool input) hands the stream a beat, and a `: ping` comment goes out after 15 s of silence
  (`heartbeat_seconds`), well inside CloudFront's 60 s between bytes. The gaps were where the app itself
  works: between rounds, after a tool, while attached documents are read before a call. A beat is now
  taken at each round's start, after each tool and before each call (it writes only after 15 s of
  silence). What still cannot beat: one blocking step (a single PDF read is bounded by its 60 s
  timeout; the model's first byte). No Terraform change.
- **Too long (item 3).** Past `stream_seconds` the turn stops (no further model call; the reply so far
  is not kept), sends `error` `sicala_too_long` ("That took too long, so Sícala stopped. Ask again with
  a shorter question." / "Ha tardado demasiado y Sícala se ha detenido. Pregunta de nuevo, más corto."),
  then `message.end` with the conversation idle and usable (a test sends the next message).
- **Why nothing caught it (item 4).** The API tests run under the CLI, which has no time limit; the
  end-to-end suite serves the API with `php artisan serve` (the CLI server: no limit) and a scripted
  model that answers at once; the image smoke test ran the real web server (FrankenPHP, 30 s) but never
  streamed; the staging smoke check calls `/api/v1/me`, not Sícala. Nothing ran a reply longer than
  30 s on the real web server until S-03 measured it. **New:** the image smoke test step **5e** runs the
  image's web server in staging mode with a throwaway fixed code and the scripted model answering after
  35 s; the reply must end cleanly (`message.end`, no `error`) and take more than 30 s. The scripted
  model gained `pause` (seconds, beating every 250 ms).
- `staging:measure streams --long-words=N` (the long reply's length) for the proof on staging.

## Tests and break-reverts

`StreamTimeLimitTest` (4): the stream's request 270 s and another request 30 s; the CLI left
unlimited; past the turn's limit `sicala_too_long`, a clean end, the conversation idle and the next
message answered; keep-alive beats between rounds and after a tool. Image smoke test 5e. Break-reverts:
four, all caught (`CH-006-break-reverts.md`), the fourth against the image: without the raised limit,
5e fails exactly as staging did (`Maximum execution time of 30 seconds exceeded`).

## Honest limits

1. A single blocking step longer than 60 s (a pathological PDF read, a very slow first byte from the
   model) can still be cut by CloudFront; each is bounded by its own timeout.
2. When a turn is stopped as too long, the partial reply and that call's usage are not stored.
3. A long stream holds one of the api task's four threads for its whole length (TD-037's number).

## Final gate board and close

Full board **19 of 19** at `e4c4e25` (`CH-006-final-gate-board.txt`): API 1361 passed, web 419, e2e on the
build 61 and on the dev server 61, the image smoke test with 5e ("a Sícala reply of 35 s ended cleanly
through the web server"); swapped order on the build 61 passed. Pushed.

CI green at `018e18f`, all six jobs: https://github.com/pedram-kh/prodmee-platform/actions/runs/46183437311 (e2e 21m41s, image 6m25s,
api 4m57s, web 3m11s, contract 1m38s, terraform 36s). `main` is fast-forwarded to "CH-006: CI green and
close" after CI is green at it; then the deploy and the proof on staging.

## On staging (after the deploy)

- Deploy https://github.com/pedram-kh/prodmee-platform/actions/runs/46187975202 at `d55cd7a`: the key
  check passed, the 11 smoke checks passed.
- `staging:measure streams --concurrent=6 --long-words=3000`:

| | Before (S-03, `aa05071`) | After (CH-006, `d55cd7a`) |
|---|---|---|
| Six short replies at once | all clean; 4 at once, 6.3 s | all clean; 4 at once, 6.1 s |
| Long reply | **cut at 30.1 s**, 44,925 bytes, no `message.end` | **49.9 s, ended cleanly**, 71,399 bytes |
| Cost | 0.0264 USD (12 calls) | 0.0685 USD (14 calls, 1,261 in, 4,438 out tokens) |

- Longer than 60 s: not measured. One reply is capped at 4,096 output tokens (`max_tokens`), about 50 s
  on Sonnet 5.5, so a plain question cannot run that long; a longer turn comes only from tool rounds,
  which beat between rounds (`StreamTimeLimitTest`). TD-037 closed with these numbers.
- The walk's W8 may now use a long question (`STAGING-walk.md`).

_Provenance: drafted by Claude Code_
