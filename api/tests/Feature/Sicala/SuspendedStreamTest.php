<?php

use App\Domain\Sicala\Provider\FakeProvider;
use App\Domain\Sicala\Provider\ModelProvider;
use App\Domain\Sicala\Provider\ProviderRequest;
use App\Domain\Tenancy\Enums\CompanyStatus;
use App\Domain\Tenancy\Models\Company;

use function Pest\Laravel\postJson;

/*
| TD-045 (Staging S-03): a company suspended while Sícala is answering gets no further provider call:
| the stream ends with `company_suspended` before the next round.
*/

/** A model that suspends the company as its first chat call ends (a suspension mid-turn). */
final class SuspendingModel implements ModelProvider
{
    public int $chatCalls = 0;

    public function __construct(private readonly FakeProvider $inner, private readonly string $companyId) {}

    public function stream(ProviderRequest $request): Generator
    {
        $result = yield from $this->inner->stream($request);
        if ($request->purpose === 'chat' && ++$this->chatCalls === 1) {
            Company::query()->whereKey($this->companyId)->update(['status' => CompanyStatus::Suspended->value]);
        }

        return $result;
    }
}

test('TD-045: suspended mid-turn, the stream stops before the next provider call', function () {
    $fake = sicalaReady()->queue(
        ['blocks' => [['tool' => 'list_team_members', 'input' => []]]],
        ['blocks' => [['text' => 'Here is your team.']]],
    );
    $company = makeCompany();
    $owner = memberOf($company, 'owner');
    $headers = actingInCompany($owner, $company);
    $id = sicalaConversation($headers, '/api/v1/company/sicala');
    $model = new SuspendingModel($fake, $company->id);
    app()->instance(ModelProvider::class, $model);

    $stream = postJson("/api/v1/company/sicala/conversations/{$id}/messages", ['text' => 'Who is on my team?'], $headers)->assertOk();

    expect(sseEvent($stream, 'error'))->toBe(['code' => 'company_suspended'])
        ->and($model->chatCalls)->toBe(1)
        ->and(collect($fake->requests)->where('purpose', 'chat')->count())->toBe(1);
});

test('TD-045: an active company\'s turn runs its rounds', function () {
    $fake = sicalaReady()->queue(
        ['blocks' => [['tool' => 'list_team_members', 'input' => []]]],
        ['blocks' => [['text' => 'Here is your team.']]],
    );
    $company = makeCompany();
    $owner = memberOf($company, 'owner');
    $headers = actingInCompany($owner, $company);
    $id = sicalaConversation($headers, '/api/v1/company/sicala');

    postJson("/api/v1/company/sicala/conversations/{$id}/messages", ['text' => 'Who is on my team?'], $headers)->assertOk()->streamedContent();

    expect(collect($fake->requests)->where('purpose', 'chat')->count())->toBe(2);
});
