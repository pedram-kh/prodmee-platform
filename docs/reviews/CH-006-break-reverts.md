# CH-006 — break-reverts

Each change applied, the named check run, the file restored. Output verbatim, filtered to the result lines. 2026-11-28.

## BR1 the stream's time limit not raised

Change in `api/app/Domain/Sicala/Stream/SicalaStream.php`:

```
- set_time_limit(self::timeLimit());
+ // removed
```

Run: `pest tests/Feature/Sicala/StreamTimeLimitTest.php` exit 1

```
  ⨯ the stream's request gets stream_seconds + 30; any other request ke… 0.95s  
  ✓ without a web limit (the CLI) the stream leaves it unlimited         0.02s  
  ✓ past stream_seconds the turn ends with sicala_too_long, cleanly, an… 1.21s  
  ✓ a reply that takes longer than the heartbeat keeps the stream alive… 0.12s  
  Tests:    1 failed, 3 passed (16 assertions)
```

Restored.

## BR2 the turn's own deadline removed

Change in `api/app/Domain/Sicala/Conversations/TurnRunner.php`:

```
- if (microtime(true) < $this->deadline) {
+ if (true) {
```

Run: `pest tests/Feature/Sicala/StreamTimeLimitTest.php` exit 1

```
  ✓ the stream's request gets stream_seconds + 30; any other request ke… 0.83s  
  ✓ without a web limit (the CLI) the stream leaves it unlimited         0.02s  
  ⨯ past stream_seconds the turn ends with sicala_too_long, cleanly, an… 1.63s  
  ✓ a reply that takes longer than the heartbeat keeps the stream alive… 0.14s  
  Tests:    1 failed, 3 passed (14 assertions)
```

Restored.

## BR3 the turn's three keep-alive beats removed

Change in `api/app/Domain/Sicala/Conversations/TurnRunner.php`: the `$out->tick()` at each round's start, after each tool and before each call removed.

Run: `pest tests/Feature/Sicala/StreamTimeLimitTest.php` exit 1

```
  ✓ the stream's request gets stream_seconds + 30; any other request ke… 0.84s  
  ✓ without a web limit (the CLI) the stream leaves it unlimited         0.01s  
  ✓ past stream_seconds the turn ends with sicala_too_long, cleanly, an… 1.17s  
  ⨯ a reply that takes longer than the heartbeat keeps the stream alive… 0.12s  
  Tests:    1 failed, 3 passed (19 assertions)
```

Restored.

## BR4 the image without the raised limit (the staging failure, reproduced)

Change in `api/app/Domain/Sicala/Stream/SicalaStream.php`: `set_time_limit(self::timeLimit());` removed; image rebuilt as `prodmee-api:ch006-br`; `scripts/smoke-image.sh prodmee-api:ch006-br` exit 1:

```
PASS  5b. worker processed an image (images supervisor): The worker processed an image: 80×40 JPEG (EXIF orientation 6) → 40×40 WebP.
FAIL  5e. a 30 s Sícala reply did not end cleanly (PHP's time limit?)
[2026-11-28 18:57:37] staging.ERROR: Maximum execution time of 30 seconds exceeded {"userId":"01a22384-a3b4-72e9-b41b-ad
```

Restored; the rebuilt image passes 5e (a 35 s reply ended cleanly).
