<?php

use App\Domain\Identity\Actions\IssueLoginCode;
use App\Domain\Identity\Jobs\SendLoginCode;
use App\Domain\Identity\Mail\LoginCodeMail;
use App\Domain\Identity\Models\LoginCode;
use App\Domain\Identity\Models\User;
use App\Support\Security\Hmac;
use Illuminate\Support\Facades\Mail;

/*
| The queued job: creates the code and mails it, only for an existing, non-disabled user
| (P1-01, D3/D4/D9). Mail is rendered for real; only sending is faked (STANDARDS §4.5).
*/

function sentCode(): string
{
    $code = null;
    Mail::assertSent(LoginCodeMail::class, function (LoginCodeMail $mail) use (&$code) {
        $code = $mail->code;

        return true;
    });
    expect($code)->toBeString();

    return (string) $code;
}

test('the job stores a six-digit code as a hash and mails it to an active user', function () {
    Mail::fake();
    $user = User::factory()->create(['email' => 'ana@example.test']);

    SendLoginCode::dispatch('ana@example.test');

    Mail::assertSent(LoginCodeMail::class, fn (LoginCodeMail $mail) => $mail->hasTo('ana@example.test'));
    $code = sentCode();
    $record = LoginCode::query()->sole();

    expect($code)->toMatch('/^\d{6}$/')
        ->and($record->email)->toBe($user->email)
        ->and($record->code_hash)->toBe(Hmac::loginCode('ana@example.test', $code))
        ->and($record->code_hash)->not->toContain($code)
        ->and($record->attempts)->toBe(0)
        ->and($record->expires_at->diffInMinutes(now(), true))->toBeBetween(9.9, 10.0);
});

test('the job stores nothing and sends nothing for an unknown email', function () {
    Mail::fake();

    SendLoginCode::dispatch('nobody@example.test');

    Mail::assertNothingSent();
    expect(LoginCode::query()->count())->toBe(0);
});

test('the job stores nothing and sends nothing for a disabled user', function () {
    Mail::fake();
    User::factory()->disabled()->create(['email' => 'off@example.test']);

    SendLoginCode::dispatch('off@example.test');

    Mail::assertNothingSent();
    expect(LoginCode::query()->count())->toBe(0);
});

test('a new request deletes the earlier codes for that email', function () {
    Mail::fake();
    User::factory()->create(['email' => 'ana@example.test']);

    SendLoginCode::dispatch('ana@example.test');
    $first = LoginCode::query()->sole();
    SendLoginCode::dispatch('ana@example.test');

    expect(LoginCode::query()->count())->toBe(1)
        ->and(LoginCode::query()->sole()->id)->not->toBe($first->id);
});

test('the login mail is rendered in English for an English user', function () {
    $mail = (new LoginCodeMail('042917', IssueLoginCode::TTL_MINUTES))->locale('en');

    $mail->assertHasSubject('Your Prodmee sign-in code');
    $mail->assertSeeInHtml('042917');
    $mail->assertSeeInHtml('Use this code to sign in to Prodmee:');
    $mail->assertSeeInHtml('It expires in 10 minutes and works once.');
    $mail->assertSeeInText('042917');
    $mail->assertSeeInText('If you did not ask for it, you can ignore this email.');
});

test('the login mail is rendered in Spanish for a Spanish user', function () {
    Mail::fake();
    User::factory()->spanish()->create(['email' => 'lucia@example.test']);

    SendLoginCode::dispatch('lucia@example.test');

    Mail::assertSent(LoginCodeMail::class, fn (LoginCodeMail $mail) => $mail->locale === 'es');
    $mail = (new LoginCodeMail(sentCode(), IssueLoginCode::TTL_MINUTES))->locale('es');
    $mail->assertHasSubject('Tu código de acceso a Prodmee');
    $mail->assertSeeInHtml('Usa este código para entrar en Prodmee:');
    $mail->assertSeeInHtml('Caduca en 10 minutos y solo sirve una vez.');
    $mail->assertSeeInText('Si no lo has pedido, puedes ignorar este correo.');
});

test('the code is never in the subject', function () {
    $mail = (new LoginCodeMail('555123', 10))->locale('en');

    $mail->assertDontSeeInText('Subject: 555123');
    expect($mail->envelope()->subject)->not->toContain('555123');
});
