<?php

namespace App\Domain\Content\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** P4: presigned PUTs for parts `from` to `to` of a story video (at most 100 at a time). */
final class VideoPartUrlsRequest extends FormRequest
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
