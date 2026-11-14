<?php

namespace App\Domain\Identity\Services;

use App\Domain\Identity\Models\PersonalAccessToken;
use App\Domain\Identity\Models\User;
use App\Domain\Platform\Services\Activity;
use App\Domain\Platform\Services\ActivityEvent;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Signed-in devices (P1-07, D6; TD-015, TD-032; P8 = A). A device is a sign-in token. What is kept
 * about it, on the token row only and for the token's life:
 * - `device_label`: browser and system family, parsed here from the User-Agent ("Firefox on
 *   macOS"); never the raw string;
 * - `country_code`: two letters, only from CloudFront's `CloudFront-Viewer-Country` header and only
 *   when the request came through a trusted proxy (TD-010), so it is empty locally;
 * - no IP address, ever.
 */
final class Devices
{
    public function __construct(private readonly Activity $activity) {}

    /** @return array{0: string|null, 1: string|null} the device label and the country code */
    public static function describe(Request $request): array
    {
        $country = null;
        if ($request->isFromTrustedProxy()) {
            $header = strtoupper((string) $request->headers->get('CloudFront-Viewer-Country', ''));
            $country = preg_match('/^[A-Z]{2}$/', $header) === 1 ? $header : null;
        }

        return [self::label($request->userAgent()), $country];
    }

    /** "Browser on System", "Browser", or null when nothing is recognised. */
    public static function label(?string $userAgent): ?string
    {
        if ($userAgent === null || $userAgent === '') {
            return null;
        }
        $browser = match (true) {
            str_contains($userAgent, 'Edg/') => 'Edge',
            str_contains($userAgent, 'OPR/') => 'Opera',
            str_contains($userAgent, 'Firefox/'), str_contains($userAgent, 'FxiOS/') => 'Firefox',
            str_contains($userAgent, 'CriOS/'), str_contains($userAgent, 'Chrome/') => 'Chrome',
            str_contains($userAgent, 'Safari/') => 'Safari',
            default => null,
        };
        $system = match (true) {
            str_contains($userAgent, 'iPhone'), str_contains($userAgent, 'iPad') => 'iOS',
            str_contains($userAgent, 'Android') => 'Android',
            str_contains($userAgent, 'CrOS') => 'ChromeOS',
            str_contains($userAgent, 'Windows') => 'Windows',
            str_contains($userAgent, 'Mac OS X'), str_contains($userAgent, 'Macintosh') => 'macOS',
            str_contains($userAgent, 'Linux') => 'Linux',
            default => null,
        };

        return match (true) {
            $browser !== null && $system !== null => "{$browser} on {$system}",
            $browser !== null => $browser,
            $system !== null => $system,
            default => null,
        };
    }

    /**
     * This person's devices, newest first; the one making the request is `current`.
     *
     * @return list<array{id: string, deviceLabel: string|null, countryCode: string|null, signedInAt: string, lastUsedAt: string|null, expiresAt: string|null, current: bool}>
     */
    public function listFor(Request $request): array
    {
        [$user, $current] = self::from($request);

        return array_values(array_map(fn (PersonalAccessToken $t): array => [
            'id' => is_string($id = $t->getKey()) ? $id : '',
            'deviceLabel' => is_string($l = $t->getAttribute('device_label')) ? $l : null,
            'countryCode' => is_string($c = $t->getAttribute('country_code')) ? $c : null,
            'signedInAt' => $t->created_at?->toIso8601String() ?? '',
            'lastUsedAt' => $t->last_used_at?->toIso8601String(),
            'expiresAt' => $t->expires_at?->toIso8601String(),
            'current' => $t->getKey() === $current->getKey(),
        ], PersonalAccessToken::query()->where('tokenable_type', $user->getMorphClass())->where('tokenable_id', $user->id)
            ->orderByDesc('created_at')->orderByDesc('id')->get()->all()));
    }

    /** Signs one of this person's devices out; another person's device is a 404. */
    public function signOut(Request $request, string $tokenId): void
    {
        [$user] = self::from($request);
        $deleted = PersonalAccessToken::query()->whereKey($tokenId)
            ->where('tokenable_type', $user->getMorphClass())->where('tokenable_id', $user->id)
            ->delete();
        if ($deleted !== 1) {
            throw new NotFoundHttpException;
        }
        $this->activity->account(ActivityEvent::DeviceSignedOut, $user->id, $user->id, ['scope' => 'one', 'count' => 1]);
    }

    /** Signs out every device but the one making the request; returns how many. */
    public function signOutOthers(Request $request): int
    {
        [$user, $current] = self::from($request);
        $deleted = PersonalAccessToken::query()->where('tokenable_type', $user->getMorphClass())->where('tokenable_id', $user->id)
            ->whereKeyNot($current->getKey())->delete();
        $count = is_int($deleted) ? $deleted : 0;
        $this->activity->account(ActivityEvent::DeviceSignedOut, $user->id, $user->id, ['scope' => 'others', 'count' => $count]);

        return $count;
    }

    /**
     * Each token's device and country, by id, for the sign-in history (TD-032).
     *
     * @param  list<string>  $tokenIds
     * @return array<string, array{deviceLabel: string|null, countryCode: string|null}>
     */
    public function describeTokens(array $tokenIds): array
    {
        if ($tokenIds === []) {
            return [];
        }
        $out = [];
        foreach (PersonalAccessToken::query()->whereKey($tokenIds)->get() as $t) {
            $out[is_string($id = $t->getKey()) ? $id : ''] = [
                'deviceLabel' => is_string($l = $t->getAttribute('device_label')) ? $l : null,
                'countryCode' => is_string($c = $t->getAttribute('country_code')) ? $c : null,
            ];
        }

        return $out;
    }

    /** @return array{0: User, 1: PersonalAccessToken} */
    private static function from(Request $request): array
    {
        $user = $request->user();
        $token = $user?->currentAccessToken();
        if (! $user instanceof User || ! $token instanceof PersonalAccessToken) {
            throw new AuthenticationException;
        }

        return [$user, $token];
    }
}
