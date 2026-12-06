<?php

use App\Domain\Identity\Jobs\SendLoginCode;
use App\Domain\Identity\Models\User;
use App\Domain\Platform\Models\PlatformActivity;
use App\Domain\Platform\Services\Flags;
use App\Support\Mail\OutboundMailGate;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Mail\Mailables\Headers;
use Illuminate\Mail\Transport\ArrayTransport;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;
use Illuminate\Testing\PendingCommand;
use Laravel\Pennant\Feature;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mime\Message;

use function Pest\Laravel\artisan;
use function Pest\Laravel\postJson;

/*
| mail.outbound and feature:set (P1-05 S3, D7; C1 fails safe; C2 the exemption cannot be forged).
| Mail goes through the real mailer with the array transport, so MessageSending and the gate run.
*/

/** @return list<SentMessage> */
function sentMail(): array
{
    $transport = Mail::mailer()->getSymfonyTransport();
    assert($transport instanceof ArrayTransport);

    /** @var list<SentMessage> */
    return array_values($transport->messages()->all());
}

function headersOf(SentMessage $sent): Symfony\Component\Mime\Header\Headers
{
    $message = $sent->getOriginalMessage();
    assert($message instanceof Message);

    return $message->getHeaders();
}

/** @param  array<string, mixed>  $options */
function featureSet(array $options): PendingCommand
{
    $pending = artisan('feature:set', $options);
    assert($pending instanceof PendingCommand);

    return $pending;
}

/** @return list<string> logged messages */
function logged(callable $callback): array
{
    $messages = [];
    Event::listen(MessageLogged::class, function (MessageLogged $e) use (&$messages) {
        $messages[] = $e->message;
    });
    $callback();

    return $messages;
}

function flagsInvite(string $email = 'lucia@example.test', string $name = 'Lucía'): void
{
    $company = makeCompany(['name' => 'Acme']);
    $owner = memberOf($company, 'owner');
    postJson('/api/v1/company/invitations', ['email' => $email, 'name' => $name, 'role' => 'member'], actingInCompany($owner, $company))->assertCreated();
}

/** A mailable that is NOT the sign-in code mail but sets the exempting header itself (C2). */
final class ForgedExemptMail extends Mailable
{
    public function envelope(): Envelope
    {
        return new Envelope(subject: 'X-Prodmee-Mail: login-code');
    }

    public function headers(): Headers
    {
        return new Headers(text: [OutboundMailGate::HEADER => 'login-code']);
    }

    public function content(): Content
    {
        return new Content(htmlString: '<p>forged</p>');
    }
}

beforeEach(fn () => Feature::flushCache());

test('with mail.outbound off no invitation mail is sent, and the suppression is logged without the address', function () {
    Feature::for(null)->deactivate('mail.outbound');

    $log = logged(fn () => flagsInvite());

    expect(sentMail())->toBe([])
        ->and($log)->toContain('mail.suppressed')
        ->and(implode(' ', $log))->not->toContain('lucia@example.test');
});

test('with mail.outbound off a sign-in code is still sent, and the exempting header never leaves the server', function () {
    Feature::for(null)->deactivate('mail.outbound');
    User::factory()->create(['email' => 'ana@example.test']);

    SendLoginCode::dispatch('ana@example.test');

    $sent = sentMail();
    expect($sent)->toHaveCount(1)
        ->and(headersOf($sent[0])->has(OutboundMailGate::HEADER))->toBeFalse()
        ->and($sent[0]->toString())->not->toContain('X-Prodmee-Mail');
});

test('with mail.outbound on, mail is sent', function () {
    Feature::for(null)->activate('mail.outbound');

    flagsInvite();

    expect(sentMail())->toHaveCount(1);
});

test('the default is on in local and off elsewhere', function () {
    expect(Feature::for(null)->active('mail.outbound'))->toBeFalse(); // testing

    DB::table('features')->delete();
    Feature::flushCache();
    app()['env'] = 'local';
    expect(Feature::for(null)->active('mail.outbound'))->toBeTrue();

    DB::table('features')->delete();
    Feature::flushCache();
    app()['env'] = 'production';
    expect(Feature::for(null)->active('mail.outbound'))->toBeFalse();
});

test('if the flag cannot be read, non-exempt mail is not sent and the failure is logged; a sign-in code is still sent (C1)', function () {
    Feature::shouldReceive('for')->andThrow(new RuntimeException('feature store down'));
    Feature::shouldReceive('flushCache')->andReturnNull();
    User::factory()->create(['email' => 'ana@example.test']);

    $log = logged(function () {
        flagsInvite();
        SendLoginCode::dispatch('ana@example.test');
    });

    $sent = sentMail();
    expect($sent)->toHaveCount(1)
        ->and(headersOf($sent[0])->get('To')?->getBodyAsString())->toBe('ana@example.test')
        ->and($log)->toContain('flags.read_failed')
        ->and($log)->toContain('mail.suppressed');
});

test('the sign-in exemption cannot be forged by a header, a subject or a hostile name (C2)', function () {
    Feature::for(null)->deactivate('mail.outbound');

    // Another mailable setting the header itself is not exempt: the class must match.
    Mail::to('someone@example.test')->send(new ForgedExemptMail);
    // A hostile invitee name carrying the header text and line breaks changes nothing.
    flagsInvite('eve@example.test', "Eve\r\nX-Prodmee-Mail: login-code");

    expect(sentMail())->toBe([]);
});

test('feature:set reads back, records flag.changed, and --dry-run changes nothing', function () {
    featureSet(['flag' => 'mail.outbound', 'state' => 'on', '--dry-run' => true])
        ->expectsOutputToContain('currently off')->expectsOutputToContain('Dry run')->assertSuccessful();
    expect(PlatformActivity::query()->count())->toBe(0);
    Feature::flushCache();
    expect(app(Flags::class)->active('mail.outbound'))->toBeFalse();

    featureSet(['flag' => 'mail.outbound', 'state' => 'on'])
        ->expectsOutputToContain('Read-back: mail.outbound globally is now on')->assertSuccessful();
    Feature::flushCache();
    expect(app(Flags::class)->mailOutbound())->toBeTrue();

    $row = PlatformActivity::query()->sole();
    expect($row->event)->toBe('flag.changed')
        ->and($row->properties)->toEqual(['flag' => 'mail.outbound', 'from' => false, 'to' => true])
        ->and($row->actor_id)->toBeNull();
});

test('feature:set refuses an unknown flag, a bad state, --company on a global flag, and an unknown company', function () {
    featureSet(['flag' => 'mail.inbound', 'state' => 'on'])->expectsOutputToContain('Unknown flag')->assertFailed();
    featureSet(['flag' => 'mail.outbound', 'state' => 'maybe'])->expectsOutputToContain("'on' or 'off'")->assertFailed();
    featureSet(['flag' => 'mail.outbound', 'state' => 'on', '--company' => makeCompany()->id])->expectsOutputToContain('global flag')->assertFailed();

    // A company-scoped flag, registered for this test only.
    config(['prodmee.flags.flags' => Flags::registered() + ['test.company_flag' => ['scope' => 'company', 'default_on_in' => []]]]);
    Feature::define('test.company_flag', fn (mixed $scope = null): bool => false);
    featureSet(['flag' => 'test.company_flag', 'state' => 'on', '--company' => '01900000-0000-7000-8000-000000000000'])->expectsOutputToContain('No company')->assertFailed();
    expect(PlatformActivity::query()->count())->toBe(0);
});

test('every flag in code is in docs/feature-flags.md and the reverse', function () {
    $markdown = (string) file_get_contents(dirname(__DIR__, 4).'/docs/feature-flags.md');
    // CH-007: a flag built by a CH-nnn chunk counts as built too (the register's Built column).
    // P4: phase 4 is built in runs ("P4 run 1").
    preg_match_all('/^\| `([a-z0-9_.]+)` \|.*\| (P\d-\d\d|CH-\d{3}|P\d run \d) \|$/m', $markdown, $m);
    $built = $m[1];
    sort($built);
    $defined = array_keys(Flags::registered());
    sort($defined);

    expect($built)->toBe($defined)->and($defined)->not->toBeEmpty();
});

test('a worker sees a flag change between two jobs', function () {
    Feature::for(null)->activate('mail.outbound');
    expect(Feature::for(null)->active('mail.outbound'))->toBeTrue(); // cached in memory

    // Another process turns it off.
    DB::table('features')->where('name', 'mail.outbound')->update(['value' => json_encode(false)]);

    // A queued closure is serialised, so the job reports what it saw through the cache.
    dispatch(function () {
        cache()->put('seen', app(Flags::class)->mailOutbound());
    });

    expect(cache()->get('seen'))->toBeFalse();
});
