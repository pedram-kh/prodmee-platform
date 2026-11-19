<?php

namespace App\Domain\Slate\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** Ask for presigned PUTs for parts `from` to `to` of a video upload (P2-05; at most 100 at a time). */
final class VideoPartsRequest extends FormRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'from' => ['required', 'integer', 'min:1', 'max:10000'],
            'to' => ['required', 'integer', 'min:1', 'max:10000', 'gte:from'],
        ];
    }
}
