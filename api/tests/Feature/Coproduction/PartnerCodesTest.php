<?php

use App\Domain\Platform\Models\CompanyActivity;
use App\Domain\Tenancy\Models\CompanyPartnerCode;
use App\Domain\Tenancy\Services\PartnerCodes;

use function Pest\Laravel\getJson;
use function Pest\Laravel\postJson;

/*
| A company's partner code (P2-02 half 2, D7, P5 = A, P7 = A; tenancy.md X5e).
*/

test('owners and admins make, see and rotate the code; the old one stops working; it is never stored in clear', function (string $role) {
    $company = makeCompany();
    $headers = actingInCompany(memberOf($company, $role), $company);

    getJson('/api/v1/company/partner-code', $headers)->assertOk()->assertJsonPath('data.code', null);
    $first = postJson('/api/v1/company/partner-code', [], $headers)->assertOk()->json('data.code');
    expect($first)->toMatch('/^[0-9A-HJKMNP-TV-Z]{4}-[0-9A-HJKMNP-TV-Z]{4}-[0-9A-HJKMNP-TV-Z]{4}$/');
    getJson('/api/v1/company/partner-code', $headers)->assertOk()->assertJsonPath('data.code', $first);
    $second = postJson('/api/v1/company/partner-code', [], $headers)->assertOk()->json('data.code');
    $codes = app(PartnerCodes::class);
    assert(is_string($first) && is_string($second));

    $row = inCompany($company, fn () => CompanyPartnerCode::query()->sole());
    expect($second)->not->toBe($first)
        ->and($codes->companyFor($first))->toBeNull()
        ->and($codes->companyFor($second))->toBe($company->id)
        ->and($codes->companyFor(strtolower(str_replace('-', ' ', $second))))->toBe($company->id)
        ->and(json_encode($row->getAttributes()))->not->toContain(str_replace('-', '', $second))
        ->and(inCompany($company, fn () => CompanyActivity::query()->where('event', 'company.partner_code_rotated')->count()))->toBe(2);
})->with(['owner', 'admin']);

test('members and externals cannot see or rotate the code', function (string $role) {
    $company = makeCompany();
    $headers = actingInCompany(memberOf($company, $role), $company);

    getJson('/api/v1/company/partner-code', $headers)->assertForbidden();
    postJson('/api/v1/company/partner-code', [], $headers)->assertForbidden();
})->with(['member', 'external']);

test('a code is 12 letters of the alphabet; anything else matches nothing', function (string $given) {
    expect(app(PartnerCodes::class)->companyFor($given))->toBeNull();
})->with(['', 'ABCD-EFGH', 'ABCD-EFGH-JKMN-P', 'ABCD-EFGH-JKU!', "'; drop table companies; --"]);
