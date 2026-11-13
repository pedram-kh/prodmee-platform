<?php

namespace App\Support\Mail;

use App\Domain\Platform\Services\Flags;
use App\Support\Security\Hmac;
use Illuminate\Mail\Events\MessageSending;
use Illuminate\Support\Facades\Log;
use Symfony\Component\Mime\Address;

/**
 * The mail.outbound gate (P1-05, D7, P6 = A). Runs on MessageSending, after the message is
 * rendered (a broken template still fails), and returns false to stop the send when the flag is
 * off or cannot be read (C1). Sign-in codes are exempt; the exemption needs both the header their
 * mailable sets in code and Laravel's own record of the mailable class (C2), and the header is
 * removed from every message, so it never leaves the server.
 */
final class OutboundMailGate
{
    public const HEADER = 'X-Prodmee-Mail';

    public function __construct(private readonly Flags $flags) {}

    public function handle(MessageSending $event): bool
    {
        $exempt = self::isExempt($event);
        $event->message->getHeaders()->remove(self::HEADER);

        if ($exempt || $this->flags->mailOutbound()) {
            return true;
        }

        $mailable = $event->data['__laravel_mailable'] ?? null;
        Log::info('mail.suppressed', [
            'mailable' => is_string($mailable) ? $mailable : null,
            'recipients_hmac' => array_map(fn (Address $a) => Hmac::email(mb_strtolower($a->getAddress())), $event->message->getTo()),
        ]);

        return false;
    }

    private static function isExempt(MessageSending $event): bool
    {
        $mailable = $event->data['__laravel_mailable'] ?? null;
        /** @var array<class-string, string> $exempt */
        $exempt = config('prodmee.flags.mail_exempt', []);
        $expected = is_string($mailable) ? ($exempt[$mailable] ?? null) : null;
        $headers = $event->message->getHeaders();

        return $expected !== null
            && $headers->has(self::HEADER)
            && $headers->get(self::HEADER)?->getBodyAsString() === $expected;
    }
}
