<?php

namespace App\Domain\Admin\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** A new company and its first owner (P1-07, D4; P11 = A: a new owner gets an invited account). */
final class CreateCompanyRequest extends FormRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'min:1', 'max:120'],
            'ownerEmail' => ['required', 'string', 'email:rfc', 'max:254'],
            'ownerName' => ['sometimes', 'nullable', 'string', 'max:120'],
            'locale' => ['sometimes', 'nullable', 'string', 'in:en,es'],
        ];
    }

    public function companyName(): string
    {
        return trim($this->string('name')->toString());
    }

    public function ownerEmail(): string
    {
        return trim($this->string('ownerEmail')->toString());
    }

    public function ownerName(): string
    {
        $name = $this->filled('ownerName') ? trim($this->string('ownerName')->toString()) : '';

        if ($name !== '') {
            return $name;
        }
        $local = strtok($this->ownerEmail(), '@');

        return is_string($local) ? $local : $this->ownerEmail();
    }

    public function ownerLocale(): string
    {
        return $this->filled('locale') ? $this->string('locale')->toString() : 'en';
    }
}
