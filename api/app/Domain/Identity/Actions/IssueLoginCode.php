<?php

namespace App\Domain\Identity\Actions;

use App\Domain\Identity\Mail\LoginCodeMail;
use App\Domain\Identity\Models\LoginCode;
use App\Domain\Identity\Models\User;
use App\Support\Security\Hmac;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

/**
 * Issues and mails a sign-in code (P1-01, D3/D4). Runs inside the queued job, never in the HTTP
 * request, so the request does the same work whether or not the email has an account.
 */
final class IssueLoginCode
{
    public const TTL_MINUTES = 10;

    public function __invoke(string $email): void
    {
        $user = User::query()->where('email', $email)->first();

        if ($user === null) {
            Log::info('auth.code.ignored', ['reason' => 'unknown_email', 'email_hmac' => Hmac::email($email)]);

            return;
        }

        if ($user->isDisabled()) {
            Log::info('auth.code.ignored', ['reason' => 'disabled', 'user_id' => $user->id]);

            return;
        }

        $code = str_pad((string) random_int(0, 999_999), 6, '0', STR_PAD_LEFT);

        DB::transaction(function () use ($email, $code): void {
            // A new request invalidates earlier codes (hard delete, MIGRATION-PLAN M6).
            LoginCode::query()->where('email', $email)->delete();
            LoginCode::query()->create([
                'email' => $email,
                'code_hash' => Hmac::loginCode($email, $code),
                'expires_at' => now()->addMinutes(self::TTL_MINUTES),
            ]);
        });

        Mail::to($user->email)
            ->locale($user->locale->value)
            ->send(new LoginCodeMail($code, self::TTL_MINUTES));

        Log::info('auth.code.requested', ['user_id' => $user->id]);
    }
}
