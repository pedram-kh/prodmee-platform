<?php

namespace App\Domain\Slate\Http\Controllers;

use App\Domain\Slate\Exceptions\LinkUnavailable;
use App\Domain\Slate\Http\Resources\PublicProjectResource;
use App\Domain\Slate\Services\PublicPages;
use App\Support\Api\Attributes\ApiErrors;
use App\Support\Api\RateLimited;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;

/**
 * The client's page for one shared project (P2-04, DA-T5): no token of a person, no company header;
 * the share token is the only key. Every unavailable case is the same 404 link_unavailable (D-A4).
 * Limits (DA-T7): `public-share` on the route, and 20 misses per 10 minutes per IP here (keyed by
 * the IP, never the token).
 */
final class PublicShareController
{
    public const MISSES = 20;

    public const MISS_WINDOW_SECONDS = 600;

    public function __construct(private readonly PublicPages $pages) {}

    /** The shared project's one-pager. */
    #[ApiErrors(LinkUnavailable::class, RateLimited::class)]
    public function show(Request $request, string $token): PublicProjectResource
    {
        self::refuseAfterMisses($request);
        $page = $this->pages->share($token) ?? self::miss($request);

        return new PublicProjectResource($page);
    }

    /** A URL to open (`inline`, PDF and images only) or download one shared document, valid 60 seconds. */
    #[ApiErrors(LinkUnavailable::class, RateLimited::class)]
    public function documentUrl(Request $request, string $token, string $document): JsonResponse
    {
        self::refuseAfterMisses($request);
        $url = $this->pages->shareDocumentUrl($token, $document, $request->boolean('download')) ?? self::miss($request);
        $ttl = config('prodmee.files.document_url_ttl_seconds');
        assert(is_int($ttl));

        return response()->json(['data' => ['url' => $url, 'expiresAt' => now()->addSeconds($ttl)->toIso8601ZuluString()]]);
    }

    public static function refuseAfterMisses(Request $request): void
    {
        $key = self::missKey($request);
        if (RateLimiter::tooManyAttempts($key, self::MISSES)) {
            throw new RateLimited(RateLimiter::availableIn($key));
        }
    }

    public static function miss(Request $request): never
    {
        RateLimiter::hit(self::missKey($request), self::MISS_WINDOW_SECONDS);

        throw new LinkUnavailable;
    }

    private static function missKey(Request $request): string
    {
        return 'public-share-miss:'.$request->ip();
    }
}
