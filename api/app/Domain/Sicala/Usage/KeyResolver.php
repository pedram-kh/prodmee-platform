<?php

namespace App\Domain\Sicala\Usage;

use App\Domain\Sicala\Models\CompanyApiKey;
use App\Domain\Sicala\Support\ApiKey;
use App\Domain\Sicala\Support\Scope;

/**
 * Which key pays for a call (P1-06, D10; Q4 = platform key by default, own key optional): the
 * company's own key when it has one, otherwise the platform key. Personal conversations use the
 * platform key. Null: Sícala is not configured (no key anywhere).
 */
final class KeyResolver
{
    public const PLATFORM = 'platform';

    public const COMPANY = 'company';

    public function for(Scope $scope): ?ApiKey
    {
        if ($scope->isCompany()) {
            $own = CompanyApiKey::query()->where('provider', 'anthropic')->first();
            if ($own !== null) {
                return new ApiKey($own->key_encrypted, self::COMPANY);
            }
        }
        $platform = config('services.anthropic.key');

        return is_string($platform) && $platform !== '' ? new ApiKey($platform, self::PLATFORM) : null;
    }
}
