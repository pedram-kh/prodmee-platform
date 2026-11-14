<?php

namespace App\Domain\Sicala\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** Rename a conversation (P1-06, C7). */
final class RenameConversationRequest extends FormRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return ['title' => ['required', 'string', 'min:1', 'max:120']];
    }

    public function title(): string
    {
        return trim($this->string('title')->toString());
    }
}
