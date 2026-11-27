<?php

/*
| Sign-in (CH-005, ruling R4; 05-SECURITY "Temporary exception: the staging fixed code", TD-079).
|
| `fixed_code`: a six-digit code that signs in any account that is not a platform admin, in place of
| the emailed code, on staging while it has no outbound mail. Off unless AUTH_FIXED_CODE is set. Its
| value is chosen by Pedram and lives only in the environment (Secrets Manager on staging); it is
| never committed, printed or logged. The application refuses to boot when it is set in production
| or is weak (App\Domain\Identity\Services\FixedCode).
*/
return [
    'fixed_code' => env('AUTH_FIXED_CODE'),
];
