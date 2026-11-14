<?php

namespace App\Domain\Sicala\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * A message to Sícala (P1-06): the person's text and, optionally, the screen they are on (a route
 * name). Nothing else: the history comes from the server (I6 T4).
 */
final class SendMessageRequest extends FormRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        $max = config('prodmee.sicala.message_max_chars');

        return [
            'text' => ['required', 'string', 'min:1', 'max:'.(is_int($max) ? $max : 8000)],
            'screen' => ['sometimes', 'nullable', 'string', 'max:64', 'regex:/^[a-z0-9._-]+$/'],
        ];
    }

    public function text(): string
    {
        return trim($this->string('text')->toString());
    }

    public function screen(): ?string
    {
        return $this->filled('screen') ? $this->string('screen')->toString() : null;
    }
}
