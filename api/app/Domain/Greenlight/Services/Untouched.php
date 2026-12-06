<?php

namespace App\Domain\Greenlight\Services;

use App\Domain\Greenlight\Models\Greenlight;
use App\Domain\Greenlight\Models\GreenlightApprover;
use App\Domain\Greenlight\Models\GreenlightChecklistItem;
use App\Domain\Greenlight\Models\GreenlightEvent;
use App\Domain\Greenlight\Models\GreenlightIntake;
use App\Domain\Greenlight\Models\GreenlightNote;
use App\Domain\Greenlight\Models\GreenlightQuadrantDocument;
use App\Domain\Greenlight\Models\GreenlightQuadrantScore;
use App\Domain\Greenlight\Models\GreenlightVote;

/**
 * CH-011 X8b (Pedram 2026-12-06): a pipeline started by mistake may be cancelled while it is still at
 * Submission with nothing entered: no intake answer and no document ticked, no approver, no note (a
 * removed one counts: it was entered), no vote; and, to be sure nothing is lost, no quadrant score or
 * document, no check-list answer and no decision-log row.
 */
final class Untouched
{
    public static function check(Greenlight $greenlight): bool
    {
        if ($greenlight->stage !== 'submission' || $greenlight->status !== 'open') {
            return false;
        }
        $intake = GreenlightIntake::query()->where('greenlight_id', $greenlight->id)->first();
        if ($intake instanceof GreenlightIntake && ($intake->fields !== [] || $intake->documents_provided !== [])) {
            return false;
        }
        $id = $greenlight->id;

        return ! GreenlightApprover::query()->where('greenlight_id', $id)->exists()
            && ! GreenlightNote::query()->withTrashed()->where('greenlight_id', $id)->exists()
            && ! GreenlightVote::query()->where('greenlight_id', $id)->exists()
            && ! GreenlightQuadrantScore::query()->where('greenlight_id', $id)->exists()
            && ! GreenlightQuadrantDocument::query()->where('greenlight_id', $id)->exists()
            && ! GreenlightChecklistItem::query()->where('greenlight_id', $id)->exists()
            && ! GreenlightEvent::query()->where('greenlight_id', $id)->exists();
    }
}
