<?php

use App\Domain\Identity\Models\User;
use App\Domain\Tenancy\Jobs\SendInvitation;
use App\Domain\Tenancy\Mail\InvitationMail;
use App\Domain\Tenancy\Models\Invitation;
use App\Support\Tenancy\CurrentCompany;
use App\Support\Tenancy\NoCurrentCompany;
use App\Support\Tenancy\RunsInCompany;
use App\Support\Tenancy\WithCompany;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

/*
| The invitation email, rendered for real (STANDARDS §4.5), and its job's company context (D3).
*/

function renderedInvitation(string $locale): string
{
    $mail = new InvitationMail(
        url: 'http://localhost:5180/invitations/accept?token=abc',
        companyName: 'Acme Films',
        inviterName: 'Olga Owner',
        role: 'admin',
        expiresAt: Carbon::parse('2026-11-26 10:00:00'),
    );

    return $mail->locale($locale)->render();
}

test('the invitation mail renders in English with company, inviter, role, link and expiry', function () {
    $html = renderedInvitation('en');

    expect($html)->toContain('Olga Owner invited you to join Acme Films as Admin.')
        ->toContain('http://localhost:5180/invitations/accept?token=abc')
        ->toContain('Accept the invitation')
        ->toContain('November 26, 2026')
        ->toContain('No password needed.');
});

test('the invitation mail renders in Spanish', function () {
    $html = renderedInvitation('es');

    expect($html)->toContain('Olga Owner te ha invitado a unirte a Acme Films como Administrador.')
        ->toContain('Aceptar la invitación')
        ->toContain('26 de noviembre de 2026');
});

test('the mail goes out in the invitee account\'s locale and links to WEB_URL', function () {
    Mail::fake();
    config(['app.web_url' => 'https://app.example.test']);
    $company = makeCompany(['name' => 'Acme']);
    $owner = memberOf($company, 'owner');
    User::factory()->spanish()->create(['email' => 'es@example.test']);

    Pest\Laravel\postJson('/api/v1/company/invitations', ['email' => 'es@example.test', 'name' => 'X', 'role' => 'member'], actingInCompany($owner, $company))->assertStatus(201);

    Mail::assertSent(InvitationMail::class, fn (InvitationMail $m) => $m->locale === 'es'
        && str_starts_with($m->url, 'https://app.example.test/invitations/accept?token=')
        && $m->envelope()->subject !== null);
});

test('the mail job without its company id fails closed', function () {
    $job = new class implements ShouldQueue
    {
        use Dispatchable;

        public function handle(): void
        {
            Invitation::query()->count();
        }
    };

    dispatch_sync($job);
})->throws(NoCurrentCompany::class);

test('SendInvitation declares its company and runs in it', function () {
    $company = makeCompany();
    $job = new SendInvitation($company->id, (string) Str::uuid7());

    expect($job)->toBeInstanceOf(RunsInCompany::class)->and($job->companyId())->toBe($company->id);
    app(WithCompany::class)->handle($job, fn () => expect(app(CurrentCompany::class)->id())->toBe($company->id));
});
