<?php

namespace App\Domain\Platform\Http\Requests;

use App\Domain\Platform\Services\NotificationType;
use Illuminate\Foundation\Http\FormRequest;

/** Notification preferences: per type, in the app and by email (P1-05, D6). */
final class UpdateNotificationPreferencesRequest extends FormRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'preferences' => ['required', 'array', 'min:1'],
            'preferences.*' => ['required', 'array:type,inApp,email'],
            'preferences.*.type' => ['required', 'string', 'distinct', 'in:'.implode(',', array_map(fn (NotificationType $t) => $t->value, NotificationType::cases()))],
            'preferences.*.inApp' => ['required', 'boolean'],
            'preferences.*.email' => ['required', 'boolean'],
        ];
    }

    /** @return array<string, array{in_app: bool, email: bool}> */
    public function preferences(): array
    {
        $out = [];
        $items = $this->validated('preferences');
        foreach (is_array($items) ? $items : [] as $item) {
            if (is_array($item) && is_string($item['type'] ?? null)) {
                $out[$item['type']] = ['in_app' => (bool) $item['inApp'], 'email' => (bool) $item['email']];
            }
        }

        return $out;
    }
}
