<?php

namespace App\Domain\Greenlight\Actions;

use App\Domain\Greenlight\Models\Greenlight;
use App\Domain\Greenlight\Models\GreenlightNote;
use App\Domain\Platform\Services\Activity;
use App\Domain\Platform\Services\ActivityEvent;
use Illuminate\Support\Facades\DB;

/**
 * A pipeline's notes (P3; prototype L6352–L6375): insiders add them; the author edits (by id, not by
 * name, as the prototype did); the author or a manager removes one (soft). The text is never in the
 * activity log.
 */
final class ManageNotes
{
    public function __construct(private readonly Activity $activity) {}

    public function add(Greenlight $greenlight, string $body, string $actorId): GreenlightNote
    {
        return DB::transaction(function () use ($greenlight, $body, $actorId): GreenlightNote {
            // CH-011 X8b: the pipeline's row, shared: a cancel in flight finishes first (then there is
            // no pipeline: 404), and a cancel that comes after waits for this note and sees it.
            Greenlight::query()->whereKey($greenlight->id)->sharedLock()->firstOrFail();
            $note = GreenlightNote::query()->create(['greenlight_id' => $greenlight->id, 'author_id' => $actorId, 'body' => trim($body)]);
            $this->activity->company(ActivityEvent::GreenlightNoteAdded, $actorId, 'project', $greenlight->project_id);

            return $note;
        });
    }

    public function edit(Greenlight $greenlight, GreenlightNote $note, string $body, string $actorId): void
    {
        DB::transaction(function () use ($greenlight, $note, $body, $actorId): void {
            if ($note->body === trim($body)) {
                return;
            }
            $note->forceFill(['body' => trim($body), 'edited_at' => now()])->save();
            $this->activity->company(ActivityEvent::GreenlightNoteEdited, $actorId, 'project', $greenlight->project_id);
        });
    }

    public function remove(Greenlight $greenlight, GreenlightNote $note, string $actorId): void
    {
        DB::transaction(function () use ($greenlight, $note, $actorId): void {
            $note->forceFill(['deleted_by' => $actorId])->save();
            $note->delete();
            $this->activity->company(ActivityEvent::GreenlightNoteDeleted, $actorId, 'project', $greenlight->project_id);
        });
    }
}
