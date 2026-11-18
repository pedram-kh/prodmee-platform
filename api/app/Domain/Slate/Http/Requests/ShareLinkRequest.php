<?php

namespace App\Domain\Slate\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Carbon;

/**
 * A share link's settings (P2-04, QA7 + PQ1 = A, QA9, C1): whether clients see the documents (off
 * unless asked) and an optional expiry, a moment in the future (the web sends the end of the chosen
 * day in the person's time zone); null or absent means no expiry.
 */
final class ShareLinkRequest extends FormRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'shareDocuments' => ['sometimes', 'boolean'],
            'expiresAt' => ['sometimes', 'nullable', 'date', 'after:now'],
        ];
    }

    public function shareDocuments(): ?bool
    {
        return $this->has('shareDocuments') ? $this->boolean('shareDocuments') : null;
    }

    public function hasExpiry(): bool
    {
        return $this->exists('expiresAt');
    }

    public function expiresAt(): ?Carbon
    {
        $value = $this->input('expiresAt');

        return is_string($value) && $value !== '' ? Carbon::parse($value)->utc() : null;
    }
}
