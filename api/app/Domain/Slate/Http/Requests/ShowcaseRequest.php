<?php

namespace App\Domain\Slate\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Carbon;

/**
 * A showcase (P2-04): a title (required on create), an optional note, one to 20 projects in order,
 * whether clients see the documents (off unless asked, C1) and an optional expiry in the future.
 */
final class ShowcaseRequest extends FormRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        $create = $this->isMethod('post');

        return [
            'title' => [$create ? 'required' : 'sometimes', 'string', 'max:120', 'regex:/\S/'],
            'note' => ['sometimes', 'nullable', 'string', 'max:500'],
            'projectIds' => [$create ? 'required' : 'sometimes', 'array', 'list', 'min:1', 'max:20'],
            'projectIds.*' => ['uuid', 'distinct'],
            'shareDocuments' => ['sometimes', 'boolean'],
            'expiresAt' => ['sometimes', 'nullable', 'date', 'after:now'],
        ];
    }

    /** @return list<string>|null */
    public function projectIds(): ?array
    {
        if (! $this->has('projectIds')) {
            return null;
        }
        /** @var list<string> $ids */
        $ids = $this->validated('projectIds');

        return $ids;
    }

    /** @return array{title?: string, note?: string|null, share_documents?: bool, expires_at?: Carbon|null} */
    public function fields(): array
    {
        $fields = [];
        if ($this->has('title')) {
            $fields['title'] = trim($this->string('title')->toString());
        }
        if ($this->exists('note')) {
            $note = $this->input('note');
            $fields['note'] = is_string($note) && trim($note) !== '' ? $note : null;
        }
        if ($this->has('shareDocuments')) {
            $fields['share_documents'] = $this->boolean('shareDocuments');
        }
        if ($this->exists('expiresAt')) {
            $value = $this->input('expiresAt');
            $fields['expires_at'] = is_string($value) && $value !== '' ? Carbon::parse($value)->utc() : null;
        }

        return $fields;
    }
}
