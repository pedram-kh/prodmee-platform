# S-01 Foundations — break-reverts

Each change applied to the working tree, the named check run, the file restored (`git diff` of the file
empty afterwards). Output verbatim, filtered to the result lines. 2026-11-27, `chunk/staging-01`.

## BR1 (TD-010) every forwarded header trusted

Change in `api/app/Http/Middleware/TrustLoadBalancer.php`:

```
-     protected function headers()
-     {
-         return Request::HEADER_X_FORWARDED_FOR;
-     }
+     protected function headers()
+     {
+         return Request::HEADER_X_FORWARDED_FOR | Request::HEADER_X_FORWARDED_HOST | Request::HEADER_X_FORWARDED_PORT | Request::HEADER_X_FORWARDED_PROTO;
+     }
```

Run: `pest tests/Feature/Http/EdgeTest.php --filter "TD-010"` exit 1

```
  ✓ TD-010: behind the load balancer, the client is the address CloudFr… 0.06s  
  ✓ TD-010: an address the client invents in X-Forwarded-For is not bel… 0.01s  
  ✓ TD-010: forwarded headers from outside the load balancer's ranges a… 0.01s  
  ⨯ TD-010: only X-Forwarded-For is trusted, never Proto, Host or Port   0.01s  
  ✓ TD-010: with no ranges set (local, CI) no proxy is trusted           0.01s  
  ✓ TD-010: TRUSTED_PROXIES is read as comma-separated ranges            0.01s  
  Failed asserting that true is false.
  Tests:    1 failed, 5 passed (16 assertions)
```

Restored.

## BR2 (TD-010) every address trusted as a proxy

Change in `api/app/Http/Middleware/TrustLoadBalancer.php`:

```
- return is_array($ranges) && $ranges !== [] ? array_values(array_filter($ranges, 'is_string')) : null;
+ return '*';
```

Run: `pest tests/Feature/Http/EdgeTest.php --filter "TD-010"` exit 1

```
  ✓ TD-010: behind the load balancer, the client is the address CloudFr… 0.05s  
  ⨯ TD-010: an address the client invents in X-Forwarded-For is not bel… 0.01s  
  ⨯ TD-010: forwarded headers from outside the load balancer's ranges a… 0.01s  
  ✓ TD-010: only X-Forwarded-For is trusted, never Proto, Host or Port   0.01s  
  ⨯ TD-010: with no ranges set (local, CI) no proxy is trusted           0.01s  
  ✓ TD-010: TRUSTED_PROXIES is read as comma-separated ranges            0.01s  
  Failed asserting that two strings are identical.
  Failed asserting that two strings are identical.
  Failed asserting that two strings are identical.
  Tests:    3 failed, 3 passed (15 assertions)
```

Restored.

## BR3 (TD-010) the middleware not installed

Change in `api/bootstrap/app.php`:

```
-         $middleware->replace(TrustProxies::class, TrustLoadBalancer::class);
- 
+ 
```

Run: `pest tests/Feature/Http/EdgeTest.php --filter "TD-010"` exit 1

```
  ⨯ TD-010: behind the load balancer, the client is the address CloudFr… 0.05s  
  ⨯ TD-010: an address the client invents in X-Forwarded-For is not bel… 0.01s  
  ✓ TD-010: forwarded headers from outside the load balancer's ranges a… 0.01s  
  ⨯ TD-010: only X-Forwarded-For is trusted, never Proto, Host or Port   0.01s  
  ✓ TD-010: with no ranges set (local, CI) no proxy is trusted           0.01s  
  ✓ TD-010: TRUSTED_PROXIES is read as comma-separated ranges            0.01s  
  Failed asserting that two strings are identical.
  Failed asserting that two strings are identical.
  Failed asserting that two strings are identical.
  Tests:    3 failed, 3 passed (13 assertions)
```

Restored.

## BR4 (TD-004) the /health limit removed

Change in `api/routes/api.php`:

```
- Route::get('/health', HealthController::class)->middleware(ThrottleHealth::class)
+ Route::get('/health', HealthController::class)
```

Run: `pest tests/Feature/Http/EdgeTest.php --filter "TD-004"` exit 1

```
  ⨯ TD-004: /health answers 30 times a minute per client address, then…  0.19s  
  ✓ TD-004: /live, the load balancer's check, is not limited             0.01s  
  ✓ TD-004: when the limit's store is unreachable, /health still report… 0.02s  
  Expected response status code [429] but received 200.
Failed asserting that 200 is identical to 429.
  Tests:    1 failed, 2 passed (74 assertions)
```

Restored.

## BR5 (TD-004) the limit's failure not caught (a cache outage becomes a 500)

Change in `api/app/Http/Middleware/ThrottleHealth.php`:

```
-         } catch (\Throwable $e) {
-             Log::warning('health.limit_unavailable', ['exception' => $e::class]);
-         }
+         } finally {
+         }
```

Run: `pest tests/Feature/Http/EdgeTest.php --filter "TD-004"` exit 1

```
  ✓ TD-004: /health answers 30 times a minute per client address, then…  0.17s  
  ✓ TD-004: /live, the load balancer's check, is not limited             0.01s  
  ⨯ TD-004: when the limit's store is unreachable, /health still report… 0.02s  
  Failed asserting that an array contains 500.
  Tests:    1 failed, 2 passed (74 assertions)
```

Restored.

## BR6 (staging) the entrypoint's APP_DEBUG refusal only for production again

Change in `api/docker/entrypoint.sh`: `production | staging)` → `production)`; image rebuilt as
`prodmee-api:s01-br`; `scripts/smoke-image.sh prodmee-api:s01-br` exit 1:

```
PASS  1. missing APP_KEY refused (exit 64): prodmee-entrypoint: refusing to start: required settings missing: APP_KEY
PASS  1c. missing WEB_URL refused (exit 64): prodmee-entrypoint: refusing to start: required settings missing: WEB_URL
PASS  1b. APP_DEBUG=true with APP_ENV=production refused (exit 64): prodmee-entrypoint: refusing to start: APP_DEBUG must be false when APP_ENV=production
FAIL  1d. APP_DEBUG=true with APP_ENV=staging: the container started instead of refusing: {"level":"info","ts":1795789963.607937,"logger":"tls","msg":"cleaning storage unit","storage":"FileStorage:/data/caddy"}
```

Restored; the rebuilt image passes (`S-01-gates.txt`: "1d. APP_DEBUG=true with APP_ENV=staging refused").

## BR7 (TD-009) the scan fails on HIGH or CRITICAL with a fix

Not a code change: the pinned scan (Trivy 0.76.2, `--severity HIGH,CRITICAL --ignore-unfixed
--exit-code 1`) run against today's image fails (exit 1): `Total: 109 (HIGH: 108, CRITICAL: 1)`, all
Debian packages of the base image. Against a probe image with `apt-get upgrade` added: 0 findings,
exit 0. The gate works both ways; Q12 decides how the image gets the fixes.

## BR8 (tag check) an untagged resource, a delete and a replace

`scripts/check-terraform-tags.test.sh` (run in CI): a fully tagged plan passes; a plan with a resource
missing `ManagedBy`, a plan with a delete and a plan with a replace each fail the check:
`check-terraform-tags self-test: PASS (tagged passes; untagged, delete and replace fail)`.

## BR9 (R6a) the second factor accepts the fixed code

Change in `api/app/Domain/Identity/Services/SecondFactors.php::verify`: a code equal to
`prodmee.auth.fixed_code` passes the second factor. `pest tests/Feature/Identity/FixedCodeTest.php
--filter admin` exit 1:

```
  ⨯ (d, R6) a platform admin signs in with the fixed code at the first…  0.88s  
  ⨯ (d) the admin console's second factor refuses the fixed code         0.03s  
  Expected response status code [422] but received 200.
Failed asserting that 200 is identical to 422.
  Expected response status code [422] but received 200.
Failed asserting that 200 is identical to 422.
  Tests:    2 failed (8 assertions)
```

Restored; both pass (2 passed, 15 assertions). (A first run with `--filter "(d"` found no tests: the
pattern is not valid; it is not counted.)
