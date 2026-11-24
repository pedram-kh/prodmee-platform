<?php

namespace App\Domain\Slate\Http\Resources;

use App\Domain\Platform\Services\DocumentFacts;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A project document (P2-03). Never a URL (P7 = A: asked for on Open or Download) and never its
 * storage key. `addedBy` only for the owner company's own people (P15 = A). `aiReadable`: Sícala and
 * auto-fill can read it (PDF not encrypted, images, spreadsheets; D3).
 *
 * @property-read DocumentView $resource
 */
final class DocumentResource extends JsonResource
{
    /** The file type the web shows (P2-03; P2-04's public pages use the same). */
    public const KINDS = [
        'application/pdf' => 'pdf',
        'image/jpeg' => 'image',
        'image/png' => 'image',
        'image/webp' => 'image',
        'application/vnd.openxmlformats-officedocument.wordprocessingml.document' => 'word',
        'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' => 'sheet',
        'application/vnd.openxmlformats-officedocument.presentationml.presentation' => 'slides',
        'application/vnd.apple.keynote' => 'keynote',
        'text/csv' => 'csv',
        // P2-05 (D-B6): screeners, played in the page for the company and its partners.
        'video/mp4' => 'video',
        'video/quicktime' => 'video',
    ];

    /** @return array{id: string, collection: string, label: string|null, name: string|null, kind: string, sizeBytes: int|null, pages: int|null, status: string, aiReadable: bool, reading: 'text'|'mixed'|'scanned'|'too_long'|'unreadable'|'protected'|'transcribed'|null, transcription: array{status: string, done: int, pages: int}|null, addedAt: string, addedBy: array{id: string, name: string}|null, pinned: bool, current: bool, can: array{manage: bool, remove: bool, transcribe: bool}} */
    public function toArray(Request $request): array
    {
        $v = $this->resource;
        $d = $v->document;
        $f = $v->file;
        $kind = self::KINDS[$f->mimeType] ?? 'file';

        return [
            'id' => $d->id,
            'collection' => $d->collection,
            'label' => $d->label,
            'name' => $f->originalName,
            'kind' => $kind,
            'sizeBytes' => $f->sizeBytes,
            'pages' => $f->pages,
            'status' => $f->status,
            'aiReadable' => self::aiReadable($kind, $f->encrypted),
            // P2-06 (C-S3, C-S4, C7): how Sícala reads a PDF, and a transcription under way or stopped.
            'reading' => self::reading($f, $d->collection),
            'transcription' => $f->transcription !== null && $f->transcription['status'] !== 'done' ? $f->transcription : null,
            'addedAt' => $d->created_at->toIso8601ZuluString(),
            'addedBy' => $d->added_by === null || $v->addedByName === null ? null : ['id' => $d->added_by, 'name' => $v->addedByName],
            // P2-05 (DB-4): a shooting plan pinned as current, and the one that is current (pinned, else newest).
            'pinned' => $d->pinned_at !== null,
            'current' => $v->current,
            'can' => ['manage' => $v->canManage, 'remove' => $v->canRemove, 'transcribe' => $v->canTranscribe],
        ];
    }

    /**
     * Live-ai run 2 (L4, Pedram's ruling on deviation 22): a pitch deck is read as pages, so it is
     * never "scanned"; another collection follows its file's reading.
     *
     * @return 'text'|'mixed'|'scanned'|'too_long'|'unreadable'|'protected'|'transcribed'|null
     */
    public static function reading(DocumentFacts $f, ?string $collection = null): ?string
    {
        return match (true) {
            $f->mimeType !== 'application/pdf' => null,
            $collection === 'pitch_deck' && $f->reading === 'scanned' && ! $f->transcribed && $f->pdf === 'ok' => null,
            $f->pdf === 'protected' => 'protected',
            $f->pdf === 'unreadable' => 'unreadable',
            $f->transcribed => 'transcribed',
            in_array($f->reading, ['text', 'mixed', 'scanned', 'too_long', 'unreadable'], true) => $f->reading,
            default => null,
        };
    }

    public static function aiReadable(string $kind, bool $encrypted): bool
    {
        return in_array($kind, ['pdf', 'image', 'word', 'slides', 'sheet', 'csv'], true) && ! ($kind === 'pdf' && $encrypted);
    }
}
