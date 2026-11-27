<?php

namespace App\Domain\Greenlight\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** An approver of Initial review or Gut-check (P3). */
final class ApproverRequest extends FormRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return ['userId' => ['required', 'uuid']];
    }
}
