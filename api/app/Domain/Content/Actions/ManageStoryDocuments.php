<?php

namespace App\Domain\Content\Actions;

use App\Domain\Content\Enums\DocumentKind;
use App\Domain\Content\Enums\MaterialVisibility;
use App\Domain\Content\Exceptions\StoryNotEditable;
use App\Domain\Content\Exceptions\TooManyMaterials;
use App\Domain\Content\Models\Story;
use App\Domain\Content\Models\StoryDocument;
use App\Domain\Content\Models\WriterProfile;
use App\Domain\Platform\Services\Activity;
use App\Domain\Platform\Services\ActivityEvent;
use App\Domain\Platform\Services\Files;
use App\Domain\Platform\Services\UploadState;
use App\Domain\Platform\Services\UploadTicket;
use App\Domain\Platform\Services\VideoTicket;
use Illuminate\Support\Facades\DB;

/**
 * A story's materials (P4, run 1): the writer uploads a document (or a video, in parts) into their
 * own files (collection `story_document`), and the confirm (or the video's completion) adds it to
 * the story with its name, kind and visibility. Renaming, the kind, Public/Gated, the order and
 * removing are the writer's. A material the worker rejects leaves the list (Files' onRejected).
 * At most 20 materials a story. Only while the story is editable (ManageStories::editable).
 */
final class ManageStoryDocuments
{
    public const FILES = 'story_document';

    public const MAX = 20;

    public function __construct(private readonly Files $files, private readonly Activity $activity) {}

    public function requestUpload(WriterProfile $writer, Story $story, string $type, int $bytes, ?string $name): UploadTicket
    {
        $this->guard($story);

        return $this->files->requestUpload(self::FILES, $type, $bytes, $writer->user_id, $name, ['story' => $story->id]);
    }

    /**
     * The upload is checked first (outside any transaction, so a refusal is kept); then the material
     * is added in a transaction with the story locked. If that fails, the file is removed.
     *
     * @param  array{name: string, kind: string, visibility: string}  $meta
     */
    public function confirm(WriterProfile $writer, Story $story, string $uploadId, array $meta): UploadState
    {
        $this->guard($story);
        $state = $this->files->confirmUpload(self::FILES, $uploadId, $writer->user_id);
        $this->addOrRemove($writer, $story, $uploadId, $meta);

        return $state;
    }

    public function startVideo(WriterProfile $writer, Story $story, string $type, int $bytes, ?string $name): VideoTicket
    {
        $this->guard($story);

        return $this->files->startVideoUpload(self::FILES, $type, $bytes, $writer->user_id, $name);
    }

    /**
     * @param  list<array{partNumber: int, etag: string}>  $parts
     * @param  array{name: string, kind: string, visibility: string}  $meta
     */
    public function completeVideo(WriterProfile $writer, Story $story, string $uploadId, array $parts, array $meta): UploadState
    {
        $this->guard($story);
        $state = $this->files->completeVideoUpload(self::FILES, $uploadId, $writer->user_id, $parts);
        $this->addOrRemove($writer, $story, $uploadId, $meta);

        return $state;
    }

    /** @param  array{name?: string, kind?: string, visibility?: string, move?: string}  $changes */
    public function update(WriterProfile $writer, Story $story, StoryDocument $document, array $changes): void
    {
        DB::transaction(function () use ($writer, $story, $document, $changes): void {
            $this->guard($story, lock: true);
            $fields = [];
            foreach (['name', 'kind', 'visibility'] as $field) {
                if (isset($changes[$field])) {
                    $document->setAttribute($field, $changes[$field]);
                    if ($document->isDirty($field)) {
                        $fields[] = $field;
                    }
                }
            }
            $document->save();
            if (isset($changes['move']) && $this->move($story, $document, $changes['move'])) {
                $fields[] = 'position';
            }
            if ($fields !== []) {
                $this->activity->account(ActivityEvent::StoryDocumentChanged, $writer->user_id, $writer->user_id, ['story' => $story->id, 'fields' => $fields]);
            }
        });
    }

    public function remove(WriterProfile $writer, Story $story, StoryDocument $document): void
    {
        DB::transaction(function () use ($writer, $story, $document): void {
            $this->guard($story, lock: true);
            $document->delete();
            $this->files->remove(self::FILES, $document->file_id);
            $this->activity->account(ActivityEvent::StoryDocumentRemoved, $writer->user_id, $writer->user_id, ['story' => $story->id, 'kind' => $document->kind->value]);
        });
    }

    /** Files' onRejected: a rejected upload leaves the story's list. */
    public static function rejected(string $fileId): void
    {
        StoryDocument::query()->where('file_id', $fileId)->delete();
    }

    /** @param  array{name: string, kind: string, visibility: string}  $meta */
    private function addOrRemove(WriterProfile $writer, Story $story, string $fileId, array $meta): void
    {
        try {
            DB::transaction(function () use ($writer, $story, $fileId, $meta): void {
                $this->guard($story, lock: true);
                // A worker that ran at once (a sync queue) may have rejected it already: not added.
                $file = $this->files->userDocuments($writer->user_id, self::FILES, [$fileId])[$fileId] ?? null;
                if ($file === null || $file->status === 'rejected') {
                    return;
                }
                $this->add($writer, $story, $fileId, $meta);
            });
        } catch (\Throwable $e) {
            $this->files->remove(self::FILES, $fileId);
            throw $e;
        }
    }

    /** @param  array{name: string, kind: string, visibility: string}  $meta */
    private function add(WriterProfile $writer, Story $story, string $fileId, array $meta): void
    {
        if (StoryDocument::query()->where('story_id', $story->id)->count() >= self::MAX) {
            throw new TooManyMaterials;
        }
        $max = StoryDocument::query()->where('story_id', $story->id)->max('position');
        $position = is_numeric($max) ? (int) $max : 0;
        StoryDocument::query()->create([
            'story_id' => $story->id,
            'file_id' => $fileId,
            'kind' => DocumentKind::from($meta['kind']),
            'name' => $meta['name'],
            'visibility' => MaterialVisibility::from($meta['visibility']),
            'position' => $position + 1,
        ]);
        $this->activity->account(ActivityEvent::StoryDocumentAdded, $writer->user_id, $writer->user_id, ['story' => $story->id, 'kind' => $meta['kind']]);
    }

    /** Swaps the document with its neighbour up or down. Whether it moved. */
    private function move(Story $story, StoryDocument $document, string $direction): bool
    {
        $list = StoryDocument::query()->where('story_id', $story->id)->orderBy('position')->orderBy('created_at')->get()->values();
        foreach ($list as $i => $row) {
            $row->position = $i + 1;
        }
        $index = $list->search(fn (StoryDocument $d) => $d->id === $document->id);
        if (! is_int($index)) {
            return false;
        }
        $other = $direction === 'up' ? $index - 1 : $index + 1;
        if ($other < 0 || $other >= $list->count()) {
            return false;
        }
        $a = $list->get($index);
        $b = $list->get($other);
        if (! $a instanceof StoryDocument || ! $b instanceof StoryDocument) {
            return false;
        }
        [$a->position, $b->position] = [$b->position, $a->position];
        foreach ($list as $row) {
            $row->save();
        }

        return true;
    }

    private function guard(Story $story, bool $lock = false): void
    {
        $row = $lock ? Story::query()->whereKey($story->id)->lockForUpdate()->first() : $story;
        if (! $row instanceof Story || ! ManageStories::editable($row)) {
            throw new StoryNotEditable;
        }
        if (! $lock && StoryDocument::query()->where('story_id', $story->id)->count() >= self::MAX) {
            throw new TooManyMaterials;
        }
    }
}
