# PROD-COMPOSE-01 — break-reverts

Each check broken on purpose, run, then restored and run again (2026-12-10, local).

## BR1 — the web container no longer proxies /api/ (location renamed /apiv1/)
```
  ✓ every API route is under a path CloudFront and the web container se… 1.08s  
  ⨯ the web container proxies the same prefixes as CloudFront, and noth… 0.02s  
  ✓ the calendar feed and the public pages' data are among the routes s… 0.01s  
  Failed asserting that two arrays are identical.
  Tests:    1 failed, 2 passed (5 assertions)
```
Restored:
```
  Tests:    3 passed (6 assertions)
```

## BR2 — nginx buffers the API's answers (proxy_buffering on)
```
PASS  stream: one chunk after 75 s of silence arrived at 75.03 s
PASS  refused at start: no, or a malformed, storage origin; a malformed trusted range
exit=0
```
**BR2 did not fail.** nginx passes each piece it reads from the API on at once even with
`proxy_buffering on` (it buffers only what the client cannot take yet), so chunks still arrived 1 s apart.
The test proves the outcome (chunks arrive as sent, with no `X-Accel-Buffering` from the API) but cannot
tell this one setting apart; `proxy_buffering off` stays as a safeguard, with `gzip off` (compression
would hold chunks back) and the API's own `X-Accel-Buffering: no`.

## BR3 — the API location loses ^~ (the dotted-path rule takes the calendar feed)
```
PASS  runs as uid 101 (not root)
FAIL  web/docker/nginx.conf does not proxy /api/
exit=1
```
## BR4 — the API's own X-Frame-Options is not hidden
```
PASS  app routes (/projects/abc, /apix, /api) -> the app, not the API
FAIL  the API's own X-Frame-Options was not hidden
exit=1
```
## BR5 — an image holding an env file (content check)
```
FAIL  forbidden files: ./usr/share/nginx/html/.env 
exit=1
```
Restored (the real image):
```
== prodmee-web:local: content check passed.
```

## BR2–BR4 restored: the full smoke test of the real image
```
PASS  started: prodmee-web: storage origin, API upstream and trusted proxy ranges set
PASS  runs as uid 101 (not root)
PASS  CloudFront's /api/* -> the API (4 paths, the calendar feed's .ics included)
PASS  app routes (/projects/abc, /apix, /api) -> the app, not the API
PASS  headers as CloudFront's policy (HSTS 31536000, DENY, nosniff, strict-origin-when-cross-origin, noindex, nofollow, CSP) on the app and the API
PASS  robots.txt: Disallow: /
PASS CSP header and meta tag match (10 directives; the header adds frame-ancestors 'none')
PASS  the CSP equals staging's CloudFront policy (edge.tf) with this storage origin
PASS  hashed asset /assets/index--YVEGmFV.js: cached a year, immutable
PASS  entry page: no-cache
PASS  missing files: 404 (no app page in their place)
PASS  client address: taken from the trusted range only; forged ones replaced
PASS  stream (no X-Accel-Buffering from the API): 5 chunks, 1 s apart, arrived at 0.01 1.02 2.02 3.02 4.03 s
PASS  stream: one chunk after 75 s of silence arrived at 75.03 s
PASS  refused at start: no, or a malformed, storage origin; a malformed trusted range
== Web image smoke test passed.
exit=0
```
