<?php

namespace App\Domain\Greenlight\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** Who manages the pipeline (P5 = A): an active owner, admin or member, or nobody. */
final class ManagerRequest extends FormRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return ['userId' => ['present', 'nullable', 'uuid']];
    }
}
