<?php

namespace App\Domain\Greenlight\Http\Requests;

use App\Domain\Greenlight\Services\Intake;
use App\Domain\Greenlight\Services\Rules;
use Illuminate\Foundation\Http\FormRequest;

/** The intake form's answers (P3, I4): any of its keys, each a line of text or a longer text; and the documents provided, as codes. */
final class IntakeRequest extends FormRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        $rules = ['fields' => ['sometimes', 'array:'.implode(',', Intake::keys())], 'documentsProvided' => ['sometimes', 'array', 'max:17'], 'documentsProvided.*' => ['string', 'in:'.implode(',', Rules::documentsProvided())]];
        foreach (Intake::keys() as $key) {
            $max = in_array($key, Intake::textKeys(), true) ? Rules::int('intake.text_max') : Rules::int('intake.line_max');
            $rules["fields.$key"] = ['nullable', 'string', "max:$max"];
        }

        return $rules;
    }
}
