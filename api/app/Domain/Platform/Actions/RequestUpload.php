<?php

namespace App\Domain\Platform\Actions;

use App\Domain\Platform\Models\CompanyFile;
use App\Domain\Platform\Models\UserFile;
use App\Domain\Platform\Services\FileCollection;
use App\Domain\Platform\Services\StorageQuota;
use App\Domain\Platform\Services\UploadTicket;
use App\Domain\Platform\Services\UserStorageQuota;
use App\Domain\Platform\Storage\ObjectStore;
use App\Support\Tenancy\CurrentCompany;
use Illuminate\Support\Str;

/**
 * Step 1 of an upload (P1-04, D4, P2 = A): a pending row and a signed POST form bound to a key the
 * server builds, the declared type and at most the declared size. The type and size were validated
 * against the collection by the form request.
 */
final class RequestUpload
{
    public function __construct(
        private readonly ObjectStore $store,
        private readonly UploadLimits $limits,
        private readonly CurrentCompany $current,
        private readonly StorageQuota $quota,
        private readonly UserStorageQuota $userQuota,
    ) {}

    /** @param  array<string, string>  $context  kept in meta.context and given back when the file is ready */
    public function __invoke(FileCollection $collection, string $type, int $bytes, string $actorId, ?string $originalName = null, array $context = []): UploadTicket
    {
        $this->limits->hit($collection->name, $actorId);
        // P2-05 (D-B6, C5): a company's file counts against its storage quota; refused before anything is signed.
        if ($collection->ownedByCompany()) {
            $this->quota->ensureRoom($bytes);
        } elseif (UserStorageQuota::applies($collection)) {
            // P4: a writer's story materials count against the writer's own cap.
            $this->userQuota->ensureRoom($actorId, $bytes);
        }

        $id = (string) Str::uuid7();
        $attributes = [
            'collection' => $collection->name,
            'declared_type' => $type,
            'declared_bytes' => $bytes,
            'uploaded_by' => $actorId,
        ];
        if ($collection->ownedByCompany()) {
            $companyId = $this->current->require();
            $file = new CompanyFile($attributes + ['s3_key' => CompanyFile::baseKey('company', $companyId, $id)]);
            $file->original_name = self::cleanName($originalName);
        } else {
            $file = new UserFile($attributes + ['user_id' => $actorId, 's3_key' => UserFile::baseKey('user', $actorId, $id)]);
            // P4: a user's documents keep their own name too (`user_files.original_name`).
            if ($collection->isDocument()) {
                $file->original_name = self::cleanName($originalName);
            }
        }
        $file->id = $id;
        if ($context !== []) {
            $file->meta = ['context' => $context];
        }
        $file->save();

        $ttl = config('prodmee.files.upload_ttl_seconds');
        assert(is_int($ttl));
        $form = $this->store->uploadForm($file->incomingKey(), $type, $bytes, $ttl);

        return new UploadTicket($file->id, $form['url'], $form['fields'], $bytes, now()->addSeconds($ttl)->toIso8601String());
    }

    /** P2-03: the name a document was uploaded under, without control characters or path parts. */
    public static function cleanName(?string $name): ?string
    {
        if ($name === null) {
            return null;
        }
        $name = preg_replace('/[\x00-\x1F\x7F]/u', '', $name) ?? '';
        $name = trim(str_replace(['/', '\\'], '_', $name));
        $name = mb_substr($name, 0, 200);

        return $name === '' ? null : $name;
    }
}
