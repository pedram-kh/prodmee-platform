<?php

namespace App\Domain\Sicala\Provider;

use RuntimeException;

/**
 * A provider failure as a code (P1-06, I6 T7): `unavailable`, `rate_limited`, `key_invalid`,
 * `refused`, `bad_request`.
 *
 * For a 4xx answer it also carries Anthropic's error `type` and `message` (walk fixes, item 1):
 * they name what the API rejected (a field path, a parameter) and are logged beside the reason,
 * so the next rejected request leaves a trace. They are not conversation text; the request body
 * and the key are never kept. Any API-key-shaped string is redacted and the message is capped
 * (upstreamDetail()).
 */
final class ProviderFailed extends RuntimeException
{
    private const MESSAGE_MAX = 500;

    public readonly ?string $upstreamMessage;

    public function __construct(
        public readonly string $reason,
        public readonly ?int $status = null,
        public readonly ?string $upstreamType = null,
        ?string $upstreamMessage = null,
    ) {
        $this->upstreamMessage = $upstreamMessage === null ? null : self::scrub($upstreamMessage);
        parent::__construct('sicala.provider.'.$reason);
    }

    /** @return array{status: int|null, upstream_type: string|null, upstream_message: string|null} */
    public function upstreamDetail(): array
    {
        return ['status' => $this->status, 'upstream_type' => $this->upstreamType, 'upstream_message' => $this->upstreamMessage];
    }

    private static function scrub(string $message): string
    {
        $redacted = (string) preg_replace('/sk-ant-[A-Za-z0-9_\-]+/', '[redacted key]', $message);

        return mb_substr($redacted, 0, self::MESSAGE_MAX);
    }
}
