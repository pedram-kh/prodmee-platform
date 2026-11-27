<?php

/*
| Sign-in (CH-005, ruling R4; 05-SECURITY "Temporary exception: the staging fixed code", TD-079).
|
| `fixed_code`: a six-digit code accepted in place of the emailed code at the first sign-in step, for
| every account (platform admins too, R6; the console's second factor still asks for the
| authenticator and refuses it), on staging while it has no outbound mail. Off unless AUTH_FIXED_CODE is set. Its
| value is chosen by Pedram and lives only in the environment (Secrets Manager on staging); it is
| never committed, printed or logged. The application refuses to boot when it is set in production
| or is weak (App\Domain\Identity\Services\FixedCode).
*/
return [
    'fixed_code' => env('AUTH_FIXED_CODE'),
];
