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
            // P2-01 (D8): the project on screen; the server adds it to the context only if visible.
            'projectId' => ['sometimes', 'nullable', 'uuid', 'required_with:documentIds'],
            // P2-03 (D11, P12 = A): documents of that project to read, at most five a message.
            'documentIds' => ['sometimes', 'array', 'max:5'],
            'documentIds.*' => ['uuid'],
            // P2-06 C-S5 (D-C3): files of this conversation (company conversations), at most five.
            'fileIds' => ['sometimes', 'array', 'max:5'],
            'fileIds.*' => ['uuid'],
        ];
    }

    /** @return list<string> */
    public function documentIds(): array
    {
        $ids = $this->input('documentIds', []);

        return is_array($ids) ? array_values(array_filter($ids, 'is_string')) : [];
    }

    /** @return list<string> */
    public function fileIds(): array
    {
        $ids = $this->input('fileIds', []);

        return is_array($ids) ? array_values(array_filter($ids, 'is_string')) : [];
    }

    public function text(): string
    {
        return trim($this->string('text')->toString());
    }

    public function screen(): ?string
    {
        return $this->filled('screen') ? $this->string('screen')->toString() : null;
    }

    public function projectId(): ?string
    {
        return $this->filled('projectId') ? $this->string('projectId')->toString() : null;
    }
}
