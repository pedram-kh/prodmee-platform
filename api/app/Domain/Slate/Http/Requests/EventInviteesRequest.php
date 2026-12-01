<?php

namespace App\Domain\Slate\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** Replace an event's invitees (CH-010 T5d): at most 50 of the company's people. */
final class EventInviteesRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'invitees' => ['present', 'array', 'max:50'],
            'invitees.*' => ['uuid', 'distinct'],
        ];
    }
}
