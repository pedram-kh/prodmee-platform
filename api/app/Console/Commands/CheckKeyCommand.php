<?php

namespace App\Console\Commands;

use App\Support\Security\Hmac;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Str;
use Throwable;

/**
 * Staging S-02: proves APP_KEY works (an encryption round trip and an HMAC) without showing it, so a bad
 * key fails the deploy (before the services move) instead of a later write.
 *
 * Found on staging's first seed: a key Laravel's encrypter refuses lets every read-only check pass and
 * fails the first encrypted write (a partner code). Prints PASS or FAIL and the exception's class, never
 * the key, the throwaway value or the exception's message.
 */
final class CheckKeyCommand extends Command
{
    protected $signature = 'app:check-key';

    protected $description = 'Check that APP_KEY encrypts, decrypts and keys an HMAC (never prints it)';

    public function handle(): int
    {
        try {
            $value = Str::random(32);
            $round = Crypt::decryptString(Crypt::encryptString($value));
            if (! hash_equals($value, $round)) {
                $this->error('FAIL APP_KEY: the encryption round trip did not return the value.');

                return self::FAILURE;
            }
            Hmac::email('key-check@example.test');
        } catch (Throwable $e) {
            $this->error('FAIL APP_KEY: '.$e::class.'. Re-enter it as `php artisan key:generate --show` prints it (base64:…).');

            return self::FAILURE;
        }
        $this->line('PASS APP_KEY: encrypt, decrypt and HMAC work');

        return self::SUCCESS;
    }
}
