<?php

namespace App\Domain\Content\Http\Resources;

use App\Domain\Content\Enums\OfferStatus;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * An offer and, in the deal room, its thread (P4 run 2, P6). `yourTurn` says whether the viewer's
 * side is the one to answer. The deal's project id is shown to the producer only; the author's id
 * never (names only).
 *
 * @property-read OfferView $resource
 */
final class OfferResource extends JsonResource
{
    /**
     * @return array{id: string, storyId: string, storyTitle: string, storyFormat: string, storyGenre: string|null, storyStatus: string, penName: string, companyName: string, dealType: string, exclusive: bool, termMonths: int, terms: list<array{label: string, value: string}>, status: string, frozenReason: string|null, yourTurn: bool, acceptedAt: string|null, projectId: string|null, createdAt: string|null, updatedAt: string|null, thread: list<array{id: string, side: string, kind: string, author: string|null, terms: list<array{label: string, value: string}>|null, note: string|null, reason: string|null, createdAt: string}>|null}
     */
    public function toArray(Request $request): array
    {
        $v = $this->resource;
        $o = $v->offer;
        $turn = $v->side === 'writer' ? OfferStatus::AwaitingWriter : OfferStatus::AwaitingProducer;
        $thread = null;
        if ($v->thread !== null) {
            $thread = [];
            foreach ($v->thread as $t) {
                $m = $t['message'];
                $thread[] = [
                    'id' => (string) $m->id,
                    'side' => (string) $m->side,
                    'kind' => (string) $m->kind,
                    'author' => $t['author'],
                    'terms' => $m->terms,
                    'note' => $m->note,
                    'reason' => $m->reason,
                    'createdAt' => $m->created_at->toIso8601ZuluString(),
                ];
            }
        }

        return [
            'id' => (string) $o->id,
            'storyId' => (string) $o->story_id,
            'storyTitle' => $v->storyTitle,
            'storyFormat' => $v->storyFormat,
            'storyGenre' => $v->storyGenre,
            'storyStatus' => $v->storyStatus,
            'penName' => $v->penName,
            'companyName' => $v->companyName,
            'dealType' => $o->deal_type->value,
            'exclusive' => (bool) $o->exclusive,
            'termMonths' => (int) $o->term_months,
            'terms' => $o->terms,
            'status' => $o->status->value,
            'frozenReason' => $o->frozen_reason?->value,
            'yourTurn' => $o->status === $turn,
            'acceptedAt' => $o->accepted_at?->toIso8601ZuluString(),
            'projectId' => $v->side === 'producer' ? $o->project_id : null,
            'createdAt' => $o->created_at?->toIso8601ZuluString(),
            'updatedAt' => $o->updated_at?->toIso8601ZuluString(),
            'thread' => $thread,
        ];
    }
}
