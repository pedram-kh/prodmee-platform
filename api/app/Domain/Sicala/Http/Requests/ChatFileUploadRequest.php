<?php

namespace App\Domain\Sicala\Http\Requests;

use App\Domain\Platform\Services\Http\UploadRequest;
use App\Domain\Sicala\Conversations\ChatFiles;

/** A file dropped into a company Sícala conversation (P2-06 C-S5, D-C3): its type, size and name. */
final class ChatFileUploadRequest extends UploadRequest
{
    public function collectionName(): string
    {
        return ChatFiles::COLLECTION;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return parent::rules() + ['name' => ['sometimes', 'nullable', 'string', 'max:255']];
    }

    public function fileName(): ?string
    {
        return $this->filled('name') ? $this->string('name')->toString() : null;
    }
}
