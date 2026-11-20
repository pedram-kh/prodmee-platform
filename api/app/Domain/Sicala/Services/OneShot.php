<?php

namespace App\Domain\Sicala\Services;

use App\Domain\Platform\Services\Flags;
use App\Domain\Sicala\Conversations\TurnRunner;
use App\Domain\Sicala\Exceptions\CapReached;
use App\Domain\Sicala\Exceptions\NotConfigured;
use App\Domain\Sicala\Exceptions\SicalaDisabled;
use App\Domain\Sicala\Provider\ModelProvider;
use App\Domain\Sicala\Provider\ProviderFailed;
use App\Domain\Sicala\Provider\ProviderRequest;
use App\Domain\Sicala\Support\ApiKey;
use App\Domain\Sicala\Support\Scope;
use App\Domain\Sicala\Usage\Budget;
use App\Domain\Sicala\Usage\KeyResolver;
use App\Domain\Sicala\Usage\UsageRecorder;

/**
 * One model call outside a conversation, for another domain (P2-03 D9, D10: auto-fill). Only Sícala
 * talks to the model (CLAUDE.md §5): the caller gives the system prompt and the user content; this
 * checks `sicala.enabled`, chooses the key (the company's own, else the platform's) and the company's
 * model, refuses when the monthly cap is reached, and records the usage under `$feature`, counted
 * in the same cap.
 */
final class OneShot
{
    public function __construct(
        private readonly ModelProvider $provider,
        private readonly KeyResolver $keys,
        private readonly Budget $budget,
        private readonly UsageRecorder $usage,
        private readonly Flags $flags,
    ) {}

    /** @throws SicalaDisabled|NotConfigured|CapReached */
    public function ready(string $userId, string $companyId, string $role): void
    {
        $this->readyFor(Scope::company($userId, $companyId, $role));
    }

    /**
     * @param  list<array<string, mixed>>  $content  the user message's blocks
     *
     * @throws SicalaDisabled|NotConfigured|CapReached|ProviderFailed
     */
    public function ask(string $userId, string $companyId, string $role, string $feature, string $system, array $content, int $maxTokens, ?string $documentId = null): string
    {
        $scope = Scope::company($userId, $companyId, $role);
        $key = $this->readyFor($scope);
        $stream = $this->provider->stream(new ProviderRequest(
            model: app(TurnRunner::class)->model($scope),
            key: $key,
            system: $system,
            messages: [['role' => 'user', 'content' => $content]],
            maxTokens: $maxTokens,
            effort: 'low',
            purpose: $feature,
        ));
        foreach ($stream as $_) {
            // The answer is read whole below.
        }
        $result = $stream->getReturn();
        $this->usage->record($scope, $feature, $result->model, null, $key->source, $result->usage, $documentId);

        return $result->text();
    }

    private function readyFor(Scope $scope): ApiKey
    {
        if ($scope->companyId !== null && ! $this->flags->active('sicala.enabled', $scope->companyId)) {
            throw new SicalaDisabled;
        }
        $key = $this->keys->for($scope) ?? throw new NotConfigured;
        if ($this->budget->reached($scope, $key->source)) {
            throw new CapReached;
        }

        return $key;
    }
}
