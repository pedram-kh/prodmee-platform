<?php

namespace App\Domain\Sicala\Usage;

use App\Domain\Sicala\Models\CompanyUsageEvent;
use App\Domain\Sicala\Models\UsageEvent;
use App\Domain\Sicala\Models\UserUsageEvent;
use App\Domain\Sicala\Provider\TokenUsage;
use App\Domain\Sicala\Support\Scope;

/**
 * One usage row per provider call (P1-06, D9), written as soon as the call's usage is known, so a
 * dropped connection never loses it. Holds ids, the model, token counts and the cost only (C3).
 */
final class UsageRecorder
{
    public function __construct(private readonly CostCalculator $cost) {}

    /** `$documentId` (P2-06 C-S4, DC-7): the document a transcription read; company rows only. */
    public function record(Scope $scope, string $feature, string $model, ?string $conversationId, string $keySource, TokenUsage $usage, ?string $documentId = null): UsageEvent
    {
        $row = $scope->isCompany() ? new CompanyUsageEvent : new UserUsageEvent;
        $row->fill([
            'user_id' => $scope->userId,
            'feature' => $feature,
            'model' => $model,
            'conversation_id' => $conversationId,
            'key_source' => $keySource,
            'input_tokens' => $usage->inputTokens,
            'output_tokens' => $usage->outputTokens,
            'cache_read_tokens' => $usage->cacheReadTokens,
            'cache_write_5m_tokens' => $usage->cacheWrite5mTokens,
            'cache_write_1h_tokens' => $usage->cacheWrite1hTokens,
            'cost_micros' => $this->cost->micros($model, $usage),
            'currency' => 'USD',
        ]);
        if ($row instanceof CompanyUsageEvent && $documentId !== null) {
            $row->setAttribute('document_id', $documentId);
        }
        $row->save();

        return $row;
    }
}
