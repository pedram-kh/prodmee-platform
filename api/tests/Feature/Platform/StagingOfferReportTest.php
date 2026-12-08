<?php

use App\Domain\Identity\Models\User;
use App\Domain\Sicala\Models\CompanyConversation;
use App\Domain\Sicala\Models\CompanyMessage;
use App\Domain\Sicala\Models\CompanyToolRun;
use App\Domain\Tenancy\Models\Company;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

/*
| Pedram's walk Z4 (2026-12-08): `staging:offer-report`, read-only, staging only (tenancy X15): the
| tool run's code, the story's status and its offers of every company, with ids, codes and dates
| only (no names, terms or notes), and whether each is the run's company's.
*/

/**
 * A company tool run as Sícala stores it after a refusal at confirm.
 *
 * @param  array<string, mixed>  $arguments
 */
function storedToolRun(Company $company, User $user, string $tool, array $arguments, string $status, string $error): string
{
    return inCompany($company, function () use ($user, $tool, $arguments, $status, $error): string {
        $c = new CompanyConversation(['user_id' => $user->id, 'door' => 'slate']);
        $c->save();
        $m = CompanyMessage::query()->create(['conversation_id' => $c->id, 'role' => 'assistant', 'content' => [['type' => 'text', 'text' => 'ok']]]);

        return CompanyToolRun::query()->create([
            'conversation_id' => $c->id, 'message_id' => $m->id, 'tool_use_id' => 'toolu_1', 'tool' => $tool, 'risk' => 'write',
            'arguments' => $arguments, 'status' => $status, 'error_code' => $error,
        ])->id;
    });
}

test('it refuses outside staging and reads nothing', function (string $environment) {
    app()->detectEnvironment(fn () => $environment);

    expect(Artisan::call('staging:offer-report', ['--run' => '01a25313-f990-72a7-aef0-62176ef16e29']))->toBe(1)
        ->and(Artisan::output())->toContain('runs only when APP_ENV=staging');
})->with(['testing', 'local', 'production']);

test('it prints the run\'s refusal and the story\'s offers, codes only, and writes nothing', function () {
    [$writer, $story, $acme, $owner, $h] = dealWorld();
    $win = makeOfferVia($story, $h, ['exclusive' => false, 'dealType' => 'shopping']);
    asCall('POST', "/me/offers/{$win}/accept", writerHeaders($writer))->assertOk();
    $north = makeCompany(['name' => 'Northlight']);
    $other = makeOfferVia($story, actingInCompany(memberOf($north, 'owner'), $north));
    $run = storedToolRun($acme, $owner, 'content_make_offer', ['storyId' => $story->id, 'dealType' => 'option', 'exclusive' => true, 'termMonths' => 12, 'terms' => [['label' => 'Secret fee', 'value' => '9 EUR']]], 'failed', 'offer_exists');

    app()->detectEnvironment(fn () => 'staging');
    $before = DB::table('offers')->count();
    expect(Artisan::call('staging:offer-report', ['--run' => $run]))->toBe(0);
    $out = Artisan::output();

    expect($out)->toContain('tool=content_make_offer status=failed error=offer_exists')
        ->toContain("story: id={$story->id} status=negotiating")
        ->toContain('offers: 2')
        ->toContain("offer: id={$win} status=accepted exclusive=no deal=shopping this_company=yes")
        ->toContain("offer: id={$other} status=awaiting_writer exclusive=yes deal=option this_company=no")
        ->and(DB::table('offers')->count())->toBe($before);
    // No term, company, company id or pen name.
    foreach (['Secret fee', 'Northlight', 'Acme', $north->id, 'La Pluma'] as $absent) {
        expect(str_contains($out, $absent))->toBeFalse();
    }
});
