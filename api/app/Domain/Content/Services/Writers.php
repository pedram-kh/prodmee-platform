<?php

namespace App\Domain\Content\Services;

use App\Domain\Content\Enums\WriterStatus;
use App\Domain\Content\Models\WriterProfile;
use App\Domain\Platform\Services\Activity;
use App\Domain\Platform\Services\ActivityEvent;
use Illuminate\Database\UniqueConstraintViolationException;

/**
 * The Content domain's service for the writer persona (P4): other domains (Identity's sign-up, the
 * `me` answer, `writer:create`) create and read it only through here.
 */
final class Writers
{
    public function __construct(private readonly Activity $activity) {}

    /**
     * Creates the persona for an account that has none. Records `writer.created` in the person's
     * account log. Must run inside the caller's transaction when it creates the account too.
     *
     * @param  'signup'|'profile'|'command'  $via
     *
     * @throws WriterExists
     */
    public function create(string $userId, string $penName, ?string $representation, string $via): string
    {
        if (WriterProfile::query()->where('user_id', $userId)->exists()) {
            throw new WriterExists;
        }
        try {
            $writer = WriterProfile::query()->create([
                'user_id' => $userId,
                'pen_name' => $penName,
                'representation' => $representation,
                'status' => WriterStatus::Active,
            ]);
        } catch (UniqueConstraintViolationException) {
            throw new WriterExists;
        }
        $this->activity->account(ActivityEvent::WriterCreated, $userId, $via === 'command' ? null : $userId, ['via' => $via]);

        return $writer->id;
    }

    /** @return array{id: string, penName: string, status: string}|null */
    public static function summary(string $userId): ?array
    {
        $writer = WriterProfile::query()->where('user_id', $userId)->first();

        return $writer === null ? null : ['id' => $writer->id, 'penName' => $writer->pen_name, 'status' => $writer->status->value];
    }

    /** P4 run 3: the person's pen name, or null without a writer persona (Sícala's Content door context). */
    public function penName(string $userId): ?string
    {
        $pen = WriterProfile::query()->where('user_id', $userId)->value('pen_name');

        return is_string($pen) ? $pen : null;
    }
}
