<?php

namespace App\Domain\Tenancy\Services;

use App\Domain\Tenancy\Models\CompanyPartnerCode;
use App\Support\Security\Hmac;
use App\Support\Tenancy\CompanyScope;
use Illuminate\Support\Facades\Crypt;

/**
 * Company partner codes (P2-02 half 2, D7, P5 = A, P7 = A). A code is 12 characters of Crockford's
 * base-32 alphabet (60 bits), shown as XXXX-XXXX-XXXX; case, spaces and dashes do not matter. It is
 * stored as an HMAC (lookup) and encrypted (shown again to the company's owners and admins).
 * Rotating replaces it: the old code stops working.
 */
final class PartnerCodes
{
    private const ALPHABET = '0123456789ABCDEFGHJKMNPQRSTVWXYZ';

    /** The current company's code, formatted, or null before one is made. */
    public function current(): ?string
    {
        $row = CompanyPartnerCode::query()->first();

        return $row === null ? null : self::format(Crypt::decryptString($row->code_encrypted));
    }

    /** Make the current company's code, or replace it; returns the new code, formatted. */
    public function rotate(string $actorId): string
    {
        $code = '';
        for ($i = 0; $i < 12; $i++) {
            $code .= self::ALPHABET[random_int(0, 31)];
        }
        $values = ['code_hmac' => Hmac::partnerCode($code), 'code_encrypted' => Crypt::encryptString($code), 'rotated_by' => $actorId];
        $row = CompanyPartnerCode::query()->first();
        if ($row === null) {
            CompanyPartnerCode::query()->create($values);
        } else {
            $row->forceFill($values)->save();
        }

        return self::format($code);
    }

    /**
     * The company a code belongs to, or null (tenancy.md X5e: the code names the company; read across
     * companies by its HMAC only).
     */
    public function companyFor(string $given): ?string
    {
        $code = self::normalise($given);
        if (strlen($code) !== 12) {
            return null;
        }
        $id = CompanyPartnerCode::query()->withoutGlobalScope(CompanyScope::class)
            ->where('code_hmac', Hmac::partnerCode($code))->value('company_id');

        return is_string($id) ? $id : null;
    }

    public static function normalise(string $given): string
    {
        $code = strtoupper((string) preg_replace('/[\s-]+/', '', $given));
        // Crockford: I and L read as 1, O as 0.
        $code = strtr($code, ['I' => '1', 'L' => '1', 'O' => '0']);

        return preg_match('/^['.self::ALPHABET.']*$/', $code) === 1 ? $code : '';
    }

    private static function format(string $code): string
    {
        return implode('-', str_split($code, 4));
    }
}
