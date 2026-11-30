<?php

namespace App\Domain\Platform\Services;

use App\Domain\Platform\Jobs\SendNotificationMail;
use App\Domain\Platform\Models\Notification;
use App\Domain\Platform\Models\NotificationPreference;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Notifies a person (P1-05, D5, D6). Safe to call inside a transaction: the work runs after commit,
 * so a rolled-back change notifies nobody. A person is never notified of their own action. The
 * in-app row and the email follow the recipient's preferences (defaults in config).
 */
final class Notifications
{
    /** @param  array<string, string|int>  $data */
    public function notify(NotificationType $type, string $recipientId, ?string $actorId, ?string $aboutCompanyId, array $data = []): void
    {
        foreach ($data as $key => $value) {
            $rule = $type->data()[$key] ?? [];
            $valid = match (true) {
                $rule === 'uuid' => is_string($value) && Str::isUuid($value),
                $rule === 'count' => is_int($value) && $value >= 0 && $value <= 100_000,
                default => in_array($value, $rule, true),
            };
            if (! $valid) {
                throw new InvalidArgumentException("{$type->value}.{$key} must be one of the allowed codes.");
            }
        }

        DB::afterCommit(function () use ($type, $recipientId, $actorId, $aboutCompanyId, $data): void {
            if ($recipientId === $actorId) {
                return;
            }
            $preferences = $this->preferencesFor($recipientId)[$type->value];

            $notificationId = null;
            if ($preferences['in_app']) {
                $notificationId = Notification::query()->create([
                    'user_id' => $recipientId,
                    'about_company_id' => $aboutCompanyId,
                    'actor_id' => $actorId,
                    'type' => $type->value,
                    'data' => $data,
                ])->id;
            }
            if ($preferences['email']) {
                SendNotificationMail::dispatch($type->value, $recipientId, $actorId, $aboutCompanyId, $data, $notificationId);
            }
        });
    }

    /** @return array<string, array{in_app: bool, email: bool}> every type, defaults merged */
    public function preferencesFor(string $userId): array
    {
        $stored = NotificationPreference::query()->where('user_id', $userId)->get()->keyBy('type');
        $out = [];
        foreach (NotificationType::cases() as $type) {
            $row = $stored->get($type->value);
            $out[$type->value] = $row instanceof NotificationPreference
                ? ['in_app' => $row->in_app, 'email' => $row->email]
                : $type->defaults();
        }

        return $out;
    }

    /** @param  array<string, array{in_app: bool, email: bool}>  $preferences */
    public function savePreferences(string $userId, array $preferences): void
    {
        DB::transaction(function () use ($userId, $preferences): void {
            foreach ($preferences as $type => $choice) {
                NotificationPreference::query()->updateOrCreate(['user_id' => $userId, 'type' => $type], $choice);
            }
        });
    }
}
