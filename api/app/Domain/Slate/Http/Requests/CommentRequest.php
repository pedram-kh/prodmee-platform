<?php

namespace App\Domain\Slate\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** An internal comment: 1 to 5,000 characters (P2-01, D7). */
final class CommentRequest extends FormRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return ['body' => ['required', 'string', 'max:5000', 'regex:/\S/']];
    }
}
