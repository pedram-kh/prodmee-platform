<?php

use App\Domain\Platform\Models\CompanyActivity;
use App\Domain\Slate\Models\BudgetPlan;
use App\Domain\Slate\Models\PreproItem;
use Illuminate\Support\Facades\DB;

use function Pest\Laravel\deleteJson;
use function Pest\Laravel\getJson;
use function Pest\Laravel\patchJson;
use function Pest\Laravel\postJson;

/*
| The budget plan (P2-05 B-S2; DB-1–DB-3, QB2 = B, QB10, QB11, DB-13, D-B1): who reads and writes it,
| money in minor units with the currency's exponent, totals summed by the database, linked
| pre-production costs counted once, no conversion, the archive rule.
*/

function budgetUrl(string $projectId, string $rest = ''): string
{
    return "/api/v1/projects/{$projectId}/budget{$rest}";
}

test('D-B1, QB2: the company and both partners read the plan; an external and a member off the project get 404', function () {
    $w = depthWorld();
    $url = budgetUrl($w['project']->id);

    foreach (['owner', 'member', 'reader', 'editor'] as $who) {
        getJson($url, ($w['as'])($who))->assertOk();
    }
    getJson($url, ($w['as'])('external'))->assertNotFound();
    getJson($url, ($w['as'])('outsider'))->assertNotFound();

    // Before any write: the company's default currency, no departments, no plan row.
    $r = getJson($url, ($w['as'])('owner'))->assertOk();
    expect($r->json('data'))->toBe(['currency' => 'EUR', 'exponent' => 2, 'budgetMinor' => 0, 'spentMinor' => 0, 'categories' => [], 'can' => ['edit' => true]])
        ->and(inCompany($w['acme'], fn () => BudgetPlan::query()->count()))->toBe(0);
    // A partner is told no currency until a plan exists (the owner's settings are not read for it).
    expect(getJson($url, ($w['as'])('reader'))->json('data.currency'))->toBeNull()
        ->and(getJson($url, ($w['as'])('editor'))->json('data.can.edit'))->toBeFalse();
});

test('QB2 = B: only the owner company\'s people on the project write; both partners get 403, an external 404', function () {
    $w = depthWorld();
    $url = budgetUrl($w['project']->id, '/categories');

    postJson($url, ['name' => 'Cast'], ($w['as'])('member'))->assertOk();
    postJson($url, ['name' => 'Crew'], ($w['as'])('editor'))->assertForbidden();
    postJson($url, ['name' => 'Crew'], ($w['as'])('reader'))->assertForbidden();
    postJson($url, ['name' => 'Crew'], ($w['as'])('external'))->assertNotFound();
    patchJson(budgetUrl($w['project']->id), ['currency' => 'USD'], ($w['as'])('editor'))->assertForbidden();

    expect(getJson(budgetUrl($w['project']->id), ($w['as'])('editor'))->json('data.categories.*.name'))->toBe(['Cast']);
});

test('DB-3: minor units with the exponent (CLP 0); totals from the database; the currency changes with no conversion', function () {
    $w = depthWorld();
    $h = ($w['as'])('owner');
    $cast = jsonString(postJson(budgetUrl($w['project']->id, '/categories'), ['name' => 'Cast'], $h), 'data.categories.0.id');
    postJson(budgetUrl($w['project']->id, "/categories/{$cast}/items"), ['label' => 'Lead', 'budgetMinor' => 150050, 'spentMinor' => 100025], $h)->assertOk();
    $r = postJson(budgetUrl($w['project']->id, "/categories/{$cast}/items"), ['label' => 'Support', 'budgetMinor' => 49950, 'spentMinor' => 0], $h)->assertOk();

    expect($r->json('data.budgetMinor'))->toBe(200000)
        ->and($r->json('data.spentMinor'))->toBe(100025)
        ->and($r->json('data.categories.0.budgetMinor'))->toBe(200000)
        ->and($r->json('data.categories.0.items.*.label'))->toBe(['Lead', 'Support']);

    $r = patchJson(budgetUrl($w['project']->id), ['currency' => 'CLP'], $h)->assertOk();
    expect($r->json('data.currency'))->toBe('CLP')->and($r->json('data.exponent'))->toBe(0)
        ->and($r->json('data.budgetMinor'))->toBe(200000);
    patchJson(budgetUrl($w['project']->id), ['currency' => 'XYZ'], $h)->assertStatus(422)->assertJsonStructure(['error' => ['fields' => ['currency']]]);
});

test('DB-3: amounts are whole minor units and never negative', function () {
    $w = depthWorld();
    $h = ($w['as'])('owner');
    $cast = jsonString(postJson(budgetUrl($w['project']->id, '/categories'), ['name' => 'Cast'], $h), 'data.categories.0.id');

    foreach ([['budgetMinor' => -1], ['spentMinor' => -1], ['budgetMinor' => 10.5], ['budgetMinor' => '1e3'], ['budgetMinor' => 100_000_000_000_001]] as $bad) {
        postJson(budgetUrl($w['project']->id, "/categories/{$cast}/items"), ['label' => 'X'] + $bad, $h)->assertUnprocessable();
    }
    expect(DB::table('budget_items')->count())->toBe(0);
});

test('DB-2: a linked department counts its pre-production list\'s live costs as spent, once; removed items do not count', function () {
    $w = depthWorld();
    $h = ($w['as'])('owner');
    postJson(budgetUrl($w['project']->id, '/standard'), [], $h)->assertOk();
    inCompany($w['acme'], function () use ($w) {
        foreach ([[1000, 'cast'], [2500, 'cast'], [700, 'crew'], [null, 'cast']] as $i => [$cost, $list]) {
            PreproItem::query()->create(['project_id' => $w['project']->id, 'list' => $list, 'name' => "P{$i}", 'cost_minor' => $cost, 'position' => $i]);
        }
        PreproItem::query()->create(['project_id' => $w['project']->id, 'list' => 'cast', 'name' => 'Gone', 'cost_minor' => 9999, 'position' => 9])->delete();
    });

    $r = getJson(budgetUrl($w['project']->id), $h)->assertOk();
    // Standard order: cast, crew, locations, equipment first.
    expect($r->json('data.categories.0.linkedMinor'))->toBe(3500)
        ->and($r->json('data.categories.0.spentMinor'))->toBe(3500)
        ->and($r->json('data.categories.1.linkedMinor'))->toBe(700)
        ->and($r->json('data.categories.2.linkedMinor'))->toBe(0)
        ->and($r->json('data.categories.4.linkedMinor'))->toBeNull()
        ->and($r->json('data.spentMinor'))->toBe(4200);
});

test('QB11: the eleven standard departments, the four linked ones linked; loading again adds only what is missing', function () {
    $w = depthWorld();
    $h = ($w['as'])('owner');
    $r = postJson(budgetUrl($w['project']->id, '/standard'), [], $h)->assertOk();
    expect($r->json('data.categories.*.name'))->toBe(['Cast', 'Crew', 'Locations', 'Equipment', 'Art & wardrobe', 'Production', 'Post-production', 'Music & sound', 'VFX', 'Marketing & delivery', 'Contingency'])
        ->and(array_values(array_filter((array) $r->json('data.categories.*.linkedList'))))->toBe(['cast', 'crew', 'locations', 'equipment']);

    $vfx = jsonString($r, 'data.categories.8.id');
    $castId = jsonString($r, 'data.categories.0.id');
    expect($r->json('data.categories.8.name'))->toBe('VFX');
    deleteJson(budgetUrl($w['project']->id, "/categories/{$vfx}"), [], $h)->assertOk();
    patchJson(budgetUrl($w['project']->id, "/categories/{$castId}"), ['name' => 'Talent'], $h)->assertOk();
    $r = postJson(budgetUrl($w['project']->id, '/standard'), [], $h)->assertOk();
    // VFX comes back at the end; the renamed linked department is not duplicated.
    expect($r->json('data.categories.*.name'))->toHaveCount(11)
        ->and($r->json('data.categories.0.name'))->toBe('Talent')
        ->and($r->json('data.categories.10.name'))->toBe('VFX');
});

test('the standard departments are named in the person\'s language', function () {
    $w = depthWorld();
    $r = postJson(budgetUrl($w['project']->id, '/standard'), [], ($w['as'])('owner') + ['Accept-Language' => 'es'])->assertOk();
    expect($r->json('data.categories.0.name'))->toBe('Reparto');
});

test('removing a department removes its lines and nothing else (soft); a line of another project is 404', function () {
    $w = depthWorld();
    $h = ($w['as'])('owner');
    $other = makeProject($w['acme']);
    $a = jsonString(postJson(budgetUrl($w['project']->id, '/categories'), ['name' => 'A'], $h), 'data.categories.0.id');
    $b = jsonString(postJson(budgetUrl($w['project']->id, '/categories'), ['name' => 'B'], $h), 'data.categories.1.id');
    postJson(budgetUrl($w['project']->id, "/categories/{$a}/items"), ['label' => 'a1'], $h)->assertOk();
    $keep = jsonString(postJson(budgetUrl($w['project']->id, "/categories/{$b}/items"), ['label' => 'b1'], $h), 'data.categories.1.items.0.id');

    deleteJson(budgetUrl($w['project']->id, "/categories/{$a}"), [], $h)->assertOk()->assertJsonCount(1, 'data.categories');
    expect(DB::table('budget_categories')->whereNotNull('deleted_at')->count())->toBe(1)
        ->and(DB::table('budget_items')->whereNotNull('deleted_at')->count())->toBe(1)
        ->and(DB::table('budget_items')->whereNull('deleted_at')->pluck('id')->all())->toBe([$keep]);

    patchJson(budgetUrl($other->id, "/items/{$keep}"), ['label' => 'x'], $h)->assertNotFound();
    deleteJson(budgetUrl($other->id, "/categories/{$b}"), [], $h)->assertNotFound();
});

test('a line is edited in part; the activity row names the kind of change only', function () {
    $w = depthWorld();
    $h = ($w['as'])('owner');
    $c = jsonString(postJson(budgetUrl($w['project']->id, '/categories'), ['name' => 'Secret dept'], $h), 'data.categories.0.id');
    $i = jsonString(postJson(budgetUrl($w['project']->id, "/categories/{$c}/items"), ['label' => 'Secret line', 'budgetMinor' => 500], $h), 'data.categories.0.items.0.id');
    $r = patchJson(budgetUrl($w['project']->id, "/items/{$i}"), ['spentMinor' => 300], $h)->assertOk();
    expect($r->json('data.categories.0.items.0'))->toBe(['id' => $i, 'label' => 'Secret line', 'budgetMinor' => 500, 'spentMinor' => 300]);

    $rows = inCompany($w['acme'], fn () => CompanyActivity::query()->where('event', 'project.budget_changed')->orderBy('created_at')->orderBy('id')->get());
    expect($rows->pluck('properties')->all())->toBe([['change' => 'category_added'], ['change' => 'item_added'], ['change' => 'item_changed']])
        ->and(json_encode($rows->all()))->not->toContain('Secret');
});

test('DB-13: every budget write on an archived project is 409; reading still works', function () {
    $w = depthWorld();
    $h = ($w['as'])('owner');
    $c = jsonString(postJson(budgetUrl($w['project']->id, '/categories'), ['name' => 'Cast'], $h), 'data.categories.0.id');
    inCompany($w['acme'], fn () => $w['project']->delete());

    postJson(budgetUrl($w['project']->id, '/categories'), ['name' => 'Crew'], $h)->assertStatus(409)->assertJsonPath('error.code', 'project_archived');
    postJson(budgetUrl($w['project']->id, '/standard'), [], $h)->assertStatus(409);
    patchJson(budgetUrl($w['project']->id), ['currency' => 'USD'], $h)->assertStatus(409);
    deleteJson(budgetUrl($w['project']->id, "/categories/{$c}"), [], $h)->assertStatus(409);
    getJson(budgetUrl($w['project']->id), $h)->assertOk();
});

test('limits: 50 departments a plan', function () {
    config(['prodmee.slate.budget.categories_per_plan' => 2]);
    $w = depthWorld();
    $h = ($w['as'])('owner');
    postJson(budgetUrl($w['project']->id, '/categories'), ['name' => 'A'], $h)->assertOk();
    postJson(budgetUrl($w['project']->id, '/categories'), ['name' => 'B'], $h)->assertOk();
    postJson(budgetUrl($w['project']->id, '/categories'), ['name' => 'C'], $h)->assertStatus(422)->assertJsonStructure(['error' => ['fields' => ['name']]]);
});
