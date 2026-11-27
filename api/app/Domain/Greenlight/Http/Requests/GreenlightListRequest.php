<?php

namespace App\Domain\Greenlight\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** The Greenlight page's filters (P9 = A): stage and status. */
final class GreenlightListRequest extends FormRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return ['stage' => ['sometimes', 'string', 'in:submission,initial,gutcheck,quadrant,ready,committee'], 'status' => ['sometimes', 'string', 'in:open,greenlit,passed']];
    }
}
