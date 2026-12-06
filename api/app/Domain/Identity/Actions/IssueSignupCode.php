<?php

namespace App\Domain\Identity\Actions;

use App\Domain\Identity\Enums\Locale;
use App\Domain\Identity\Mail\SignupMail;
use App\Domain\Identity\Models\LoginCode;
use App\Domain\Identity\Models\User;
use App\Support\Security\Hmac;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

/**
 * P4 (Clearance Q3): the sign-up request's work, in the queued job, so the request answers the same
 * whether or not the email has an account. An unknown email gets a sign-up code (only its HMAC is
 * kept, in `login_codes`, 10 minutes); an email with an account gets a message with no code; a
 * disabled account gets nothing. **No account is created here.**
 */
final class IssueSignupCode
{
    public function __invoke(string $email, string $locale): void
    {
        $locale = in_array($locale, Locale::active(), true) ? $locale : Locale::En->value;
        $user = User::query()->where('email', $email)->first();

        if ($user !== null) {
            if ($user->isDisabled()) {
                Log::info('auth.signup.ignored', ['reason' => 'disabled', 'user_id' => $user->id]);

                return;
            }
            Mail::to($user->email)->locale($user->locale->value)->send(new SignupMail(null, IssueLoginCode::TTL_MINUTES));
            Log::info('auth.signup.existing', ['user_id' => $user->id]);

            return;
        }

        $code = str_pad((string) random_int(0, 999_999), 6, '0', STR_PAD_LEFT);
        DB::transaction(function () use ($email, $code): void {
            // A new request invalidates earlier codes for this email (as a sign-in code request).
            LoginCode::query()->where('email', $email)->delete();
            LoginCode::query()->create([
                'email' => $email,
                'code_hash' => Hmac::loginCode($email, $code),
                'expires_at' => now()->addMinutes(IssueLoginCode::TTL_MINUTES),
            ]);
        });

        Mail::to($email)->locale($locale)->send(new SignupMail($code, IssueLoginCode::TTL_MINUTES));
        Log::info('auth.signup.requested', ['email_hmac' => Hmac::email($email)]);
    }
}
