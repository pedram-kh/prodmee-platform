<?php

use App\Domain\Slate\Services\PublicPages;
use App\Domain\Slate\Services\ShareTokens;
use App\Domain\Tenancy\Enums\CompanyStatus;
use Illuminate\Support\Facades\DB;

/*
| X6a (P2-04, D-A2, D-A4; tenancy.md X6a): a link or showcase is found by its token's SHA-256 in any
| company, only while it is live and its company active. A malformed token never reaches the database.
*/

test('a live link is found by its token in any company; its stored row never holds the token', function () {
    $acme = makeCompany();
    [$link, $token] = makeShareLink(makeProject($acme));

    expect(app(PublicPages::class)->shareLink($token)?->id)->toBe($link->id)
        ->and(DB::table('project_share_links')->where('id', $link->id)->value('token_hash'))->toBe(hash('sha256', $token))
        ->and(json_encode(DB::table('project_share_links')->where('id', $link->id)->first()))->not->toContain(substr($token, 4));
});

test('revoked, expired, unknown or malformed tokens, and a suspended company, find nothing', function () {
    $acme = makeCompany();
    $project = makeProject($acme);
    [, $revoked] = makeShareLink($project, ['revoked_at' => now()]);
    [, $expired] = makeShareLink(makeProject($acme), ['expires_at' => now()->subMinute()]);
    [, $live] = makeShareLink(makeProject($acme), ['expires_at' => now()->addDay()]);
    $pages = app(PublicPages::class);

    DB::enableQueryLog();
    $malformed = $pages->shareLink("shr_'; drop table projects; --");
    expect(DB::getQueryLog())->toBe([]);

    expect($malformed)->toBeNull()
        ->and($pages->shareLink($revoked))->toBeNull()
        ->and($pages->shareLink($expired))->toBeNull()
        ->and($pages->shareLink('shr_'.str_repeat('a', 43)))->toBeNull()
        ->and($pages->shareLink($live))->not->toBeNull()
        ->and($pages->showcase($live))->toBeNull();

    DB::table('companies')->where('id', $acme->id)->update(['status' => CompanyStatus::Suspended->value]);
    expect($pages->shareLink($live))->toBeNull();
});

test('C2: a deleted showcase stops at once; a legacy-shaped token is accepted by the validator', function () {
    $acme = makeCompany();
    [$showcase, $token] = makeShowcase($acme, [makeProject($acme)]);
    $pages = app(PublicPages::class);

    expect($pages->showcase($token)?->id)->toBe($showcase->id);
    inCompany($acme, fn () => $showcase->delete());
    expect($pages->showcase($token))->toBeNull()
        ->and(ShareTokens::valid(ShareTokens::SHARE, 'shr_'.str_repeat('A', 24)))->toBeTrue()
        ->and(ShareTokens::valid(ShareTokens::SHOWCASE, 'sc_'.str_repeat('a', 24)))->toBeTrue()
        ->and(ShareTokens::valid(ShareTokens::SHARE, 'sc_'.str_repeat('a', 24)))->toBeFalse()
        ->and(ShareTokens::valid(ShareTokens::SHARE, 'shr_short'))->toBeFalse();
});
