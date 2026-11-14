<?php

use App\Domain\Identity\Jobs\SendLoginCode;
use App\Domain\Identity\Mail\LoginCodeMail;
use App\Domain\Identity\Models\PersonalAccessToken;
use App\Domain\Identity\Models\User;
use App\Domain\Identity\Services\Devices;
use App\Domain\Platform\Models\AccountActivity;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;

use function Pest\Laravel\deleteJson;
use function Pest\Laravel\getJson;
use function Pest\Laravel\postJson;
use function Pest\Laravel\withHeaders;

/*
| P1-07 D6, TD-015, TD-032, P8 = A: signed-in devices. A device is a sign-in token; it is described
| by browser and system family and, behind a trusted proxy only, a country. No IP address and no raw
| User-Agent is stored. Each person sees and signs out their own devices only.
*/

const FIREFOX_MAC = 'Mozilla/5.0 (Macintosh; Intel Mac OS X 14.4; rv:126.0) Gecko/20100101 Firefox/126.0';
const SAFARI_IPHONE = 'Mozilla/5.0 (iPhone; CPU iPhone OS 17_4 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.4 Mobile/15E148 Safari/604.1';

/**
 * Signs in with a code from a given browser; returns the token.
 *
 * @param  array<string, string>  $headers
 */
function signInFrom(User $user, string $userAgent, array $headers = []): string
{
    Mail::fake();
    SendLoginCode::dispatch($user->email);
    $code = '';
    Mail::assertSent(LoginCodeMail::class, function (LoginCodeMail $mail) use (&$code): bool {
        $code = $mail->code;

        return true;
    });
    app('auth')->forgetGuards();

    return jsonString(withHeaders(['User-Agent' => $userAgent, ...$headers])->postJson('/api/v1/auth/login', ['email' => $user->email, 'code' => $code])->assertOk(), 'data.token');
}

test('the device label is the browser and system family, and nothing else', function (?string $ua, ?string $label) {
    expect(Devices::label($ua))->toBe($label);
})->with([
    [FIREFOX_MAC, 'Firefox on macOS'],
    [SAFARI_IPHONE, 'Safari on iOS'],
    ['Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/125.0 Safari/537.36 Edg/125.0', 'Edge on Windows'],
    ['Mozilla/5.0 (Linux; Android 14) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/125.0 Mobile Safari/537.36', 'Chrome on Android'],
    ['curl/8.4.0', null],
    [null, null],
]);

test('signing in records the device label on the token, never the raw User-Agent or an IP address; no country without a trusted proxy', function () {
    $user = User::factory()->create();
    signInFrom($user, FIREFOX_MAC, ['CloudFront-Viewer-Country' => 'ES']);
    $token = PersonalAccessToken::query()->where('tokenable_id', $user->id)->sole();

    expect($token->getAttribute('device_label'))->toBe('Firefox on macOS')
        ->and($token->getAttribute('country_code'))->toBeNull()
        ->and(array_intersect(Schema::getColumnListing('personal_access_tokens'), ['ip_address', 'ip', 'user_agent']))->toBe([])
        ->and(str_contains((string) json_encode($token->getAttributes()), 'Gecko'))->toBeFalse();
});

test('behind a trusted proxy, the country comes from the edge header', function () {
    TrustProxies::at(['127.0.0.1']);
    try {
        $user = User::factory()->create();
        signInFrom($user, SAFARI_IPHONE, ['CloudFront-Viewer-Country' => 'es']);
        expect(PersonalAccessToken::query()->where('tokenable_id', $user->id)->value('country_code'))->toBe('ES');
    } finally {
        TrustProxies::flushState();
    }
});

test('a person lists their own devices, newest first, with the current one marked', function () {
    $ana = User::factory()->create();
    signInFrom($ana, FIREFOX_MAC);
    $current = signInFrom($ana, SAFARI_IPHONE);
    signInFrom(User::factory()->create(), FIREFOX_MAC);

    app('auth')->forgetGuards();
    $devices = getJson('/api/v1/me/devices', ['Authorization' => 'Bearer '.$current])->assertOk()->json('data');
    expect(array_map(fn (mixed $d): array => [data_get($d, 'deviceLabel'), data_get($d, 'current')], (array) $devices))
        ->toBe([['Safari on iOS', true], ['Firefox on macOS', false]]);
});

test('a person signs one device out; it is refused at once; another person\'s device is a 404', function () {
    $ana = User::factory()->create();
    $laptop = signInFrom($ana, FIREFOX_MAC);
    $phone = signInFrom($ana, SAFARI_IPHONE);
    $bruno = signInFrom(User::factory()->create(), FIREFOX_MAC);
    $laptopId = explode('|', $laptop)[0];
    $brunoId = explode('|', $bruno)[0];

    app('auth')->forgetGuards();
    deleteJson("/api/v1/me/devices/{$brunoId}", [], ['Authorization' => 'Bearer '.$phone])->assertNotFound();
    app('auth')->forgetGuards();
    deleteJson("/api/v1/me/devices/{$laptopId}", [], ['Authorization' => 'Bearer '.$phone])->assertNoContent();
    app('auth')->forgetGuards();
    getJson('/api/v1/me', ['Authorization' => 'Bearer '.$laptop])->assertUnauthorized();
    app('auth')->forgetGuards();
    getJson('/api/v1/me', ['Authorization' => 'Bearer '.$bruno])->assertOk();
    expect(AccountActivity::query()->where('user_id', $ana->id)->where('event', 'auth.device_signed_out')->value('properties'))->toEqual(['scope' => 'one', 'count' => 1]);
});

test('signing out everywhere else keeps only the current device', function () {
    $ana = User::factory()->create();
    $a = signInFrom($ana, FIREFOX_MAC);
    signInFrom($ana, FIREFOX_MAC);
    $current = signInFrom($ana, SAFARI_IPHONE);

    app('auth')->forgetGuards();
    postJson('/api/v1/me/devices/sign-out-others', [], ['Authorization' => 'Bearer '.$current])->assertOk()->assertJsonPath('data.signedOut', 2);
    app('auth')->forgetGuards();
    getJson('/api/v1/me', ['Authorization' => 'Bearer '.$a])->assertUnauthorized();
    app('auth')->forgetGuards();
    getJson('/api/v1/me', ['Authorization' => 'Bearer '.$current])->assertOk();
});

test('sign-in history shows where while the device is signed in, and nothing once it is signed out (TD-032)', function () {
    $ana = User::factory()->create();
    $laptop = signInFrom($ana, FIREFOX_MAC);
    $phone = signInFrom($ana, SAFARI_IPHONE);

    app('auth')->forgetGuards();
    $history = getJson('/api/v1/me/sign-ins', ['Authorization' => 'Bearer '.$phone])->assertOk()->json('data');
    expect(array_map(fn (mixed $e): array => [data_get($e, 'deviceLabel'), data_get($e, 'signedIn')], (array) $history))
        ->toBe([['Safari on iOS', true], ['Firefox on macOS', true]]);

    app('auth')->forgetGuards();
    deleteJson('/api/v1/me/devices/'.explode('|', $laptop)[0], [], ['Authorization' => 'Bearer '.$phone])->assertNoContent();
    app('auth')->forgetGuards();
    $after = getJson('/api/v1/me/sign-ins', ['Authorization' => 'Bearer '.$phone])->json('data');
    expect(collect((array) $after)->where('event', 'auth.signed_in')->map(fn (mixed $e) => [data_get($e, 'deviceLabel'), data_get($e, 'signedIn')])->values()->all())
        ->toBe([['Safari on iOS', true], [null, false]]);
});
