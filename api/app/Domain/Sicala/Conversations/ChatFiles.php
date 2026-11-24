<?php

namespace App\Domain\Sicala\Conversations;

use App\Domain\Platform\Services\DocumentFacts;
use App\Domain\Platform\Services\Files;
use App\Domain\Platform\Services\UploadState;
use App\Domain\Platform\Services\UploadTicket;
use App\Domain\Sicala\Models\Conversation;
use App\Domain\Sicala\Models\ConversationFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Files dropped into a company Sícala conversation (P2-06 C-S5, D-C3, QC1 = A, QC2 = B): uploaded
 * through Platform's pipeline as the collection `sicala_attachment` (the same type, size, magic-byte
 * and worker checks as a project document), linked to one conversation, and seen only by that
 * conversation's owner (every caller has found the conversation through Conversations::find, the
 * owner's rule). Sícala reads them as documents; `place_file` files one into a project. A file never
 * filed is removed after 30 days (sicala:prune).
 */
final class ChatFiles
{
    public const COLLECTION = 'sicala_attachment';

    public const KEEP_DAYS = 30;

    public function __construct(private readonly Files $files) {}

    public function requestUpload(string $type, int $bytes, ?string $name, string $actorId): UploadTicket
    {
        return $this->files->requestUpload(self::COLLECTION, $type, $bytes, $actorId, $name);
    }

    public function confirm(Conversation $conversation, string $uploadId, string $actorId): UploadState
    {
        $declared = $this->files->documents(self::COLLECTION, [$uploadId])[$uploadId] ?? null;
        if ($declared === null || $declared->uploadedBy !== $actorId) {
            throw ValidationException::withMessages(['upload' => __('slate.validation.document_upload')]);
        }

        return DB::transaction(function () use ($conversation, $uploadId, $actorId): UploadState {
            $state = $this->files->confirmUpload(self::COLLECTION, $uploadId, $actorId);
            ConversationFile::query()->create(['conversation_id' => $conversation->id, 'file_id' => $uploadId, 'added_by' => $actorId]);

            return $state;
        });
    }

    public function uploadState(string $uploadId, string $actorId): UploadState
    {
        return $this->files->uploadState(self::COLLECTION, $uploadId, $actorId);
    }

    /**
     * The conversation's files, newest first, with their facts.
     *
     * @return list<array{link: ConversationFile, file: DocumentFacts}>
     */
    public function of(Conversation $conversation): array
    {
        $links = ConversationFile::query()->where('conversation_id', $conversation->id)->orderByDesc('created_at')->get()->all();
        $facts = $this->files->documents(self::COLLECTION, array_values(array_map(fn (ConversationFile $l) => $l->file_id, $links)));
        $list = [];
        foreach ($links as $link) {
            if (isset($facts[$link->file_id])) {
                $list[] = ['link' => $link, 'file' => $facts[$link->file_id]];
            }
        }

        return $list;
    }

    /**
     * This conversation's files not yet filed and ready to read, oldest first: name and id only,
     * never content (P2-06 walk 1, F1). The id is the one find() and place_file accept.
     *
     * @return list<array{id: string, name: string}>
     */
    public function unfiled(string $conversationId): array
    {
        $ids = array_values(array_map(fn (ConversationFile $l): string => $l->file_id, ConversationFile::query()
            ->where('conversation_id', $conversationId)->whereNull('filed_at')->orderBy('created_at')->orderBy('file_id')->get()->all()));
        $facts = $this->files->documents(self::COLLECTION, $ids);
        $list = [];
        foreach ($ids as $id) {
            $file = $facts[$id] ?? null;
            if ($file !== null && $file->ready()) {
                $list[] = ['id' => $id, 'name' => $file->originalName ?? 'file'];
            }
        }

        return $list;
    }

    /** A ready file of this conversation, or null. */
    public function find(string $conversationId, string $fileId): ?DocumentFacts
    {
        if (preg_match('/^[0-9a-f-]{36}$/i', $fileId) !== 1 || ! ConversationFile::query()->where('conversation_id', $conversationId)->where('file_id', $fileId)->exists()) {
            return null;
        }
        $file = $this->files->documents(self::COLLECTION, [$fileId])[$fileId] ?? null;

        return $file !== null && $file->ready() ? $file : null;
    }

    /**
     * The person's message references to files of this conversation (ready ones only), or a 422.
     *
     * @param  list<string>  $fileIds
     * @return list<array<string, string>>
     */
    public function references(Conversation $conversation, array $fileIds): array
    {
        $blocks = [];
        foreach (array_values(array_unique($fileIds)) as $id) {
            $file = $this->find($conversation->id, $id) ?? throw ValidationException::withMessages(['fileIds' => __('slate.validation.document_upload')]);
            $blocks[] = ['type' => Attachments::TYPE, 'document_id' => $id, 'chat_conversation_id' => $conversation->id, 'name' => $file->originalName ?? 'file'];
        }

        return $blocks;
    }

    /**
     * Files of a conversation Sícala may read now (Attachments, for a reference of that conversation).
     *
     * @param  list<string>  $fileIds
     * @return list<array{id: string, title: string, file: DocumentFacts}>
     */
    public function readable(string $conversationId, array $fileIds): array
    {
        $list = [];
        foreach ($fileIds as $id) {
            $file = $this->find($conversationId, $id);
            if ($file !== null) {
                $list[] = ['id' => $id, 'title' => $file->originalName ?? 'file', 'file' => $file];
            }
        }

        return $list;
    }

    public function markFiled(string $conversationId, string $fileId): void
    {
        ConversationFile::query()->where('conversation_id', $conversationId)->where('file_id', $fileId)->update(['filed_at' => now()]);
    }

    /**
     * In the current company: files never filed and older than 30 days are removed (their objects
     * by files:prune later). How many.
     */
    public function prune(int $limit, bool $dryRun): int
    {
        $old = ConversationFile::query()->whereNull('filed_at')->where('created_at', '<', now()->subDays(self::KEEP_DAYS))->orderBy('created_at')->limit($limit)->get();
        if ($dryRun) {
            return $old->count();
        }
        foreach ($old as $link) {
            DB::transaction(function () use ($link): void {
                $link->delete();
                $this->files->remove(self::COLLECTION, $link->file_id);
            });
        }

        return $old->count();
    }

    /**
     * Of these file ids, those still linked to a conversation (files:prune keeps them).
     *
     * @param  list<string>  $fileIds
     * @return list<string>
     */
    public static function referenced(array $fileIds): array
    {
        /** @var list<string> */
        return ConversationFile::query()->whereIn('file_id', $fileIds)->pluck('file_id')->all();
    }
}
