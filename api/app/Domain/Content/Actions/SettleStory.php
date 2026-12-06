<?php

namespace App\Domain\Content\Actions;

use App\Domain\Content\Enums\StoryStatus;
use App\Domain\Content\Models\Story;
use App\Domain\Content\Services\WriterOffers;

/**
 * A published, unoptioned story's status follows its offers (P6 = A, the prototype): `negotiating`
 * while any company's offer on it is open, `available` otherwise. Called with the story row already
 * locked, after an offer changed, in the same transaction. An optioned or withdrawn story is left
 * alone.
 */
final class SettleStory
{
    public static function settle(Story $locked): void
    {
        if (! in_array($locked->status, [StoryStatus::Available, StoryStatus::Negotiating], true)) {
            return;
        }
        $next = WriterOffers::openCount($locked->id) > 0 ? StoryStatus::Negotiating : StoryStatus::Available;
        if ($next !== $locked->status) {
            $locked->forceFill(['status' => $next])->save();
        }
    }
}
