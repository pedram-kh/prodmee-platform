<?php

namespace App\Domain\Content\Services;

use App\Domain\Platform\Services\Flags;
use App\Domain\Platform\Services\NotificationType;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * CH-012 (H1–H3; P1 = C): whether the content marketplace exists for a context. The one service every
 * check asks (the `content` middleware, notices, Sícala, the resources). Writers follow the global
 * value of `content.enabled`; a company's people follow the global value AND the company not being
 * kept out. Fails closed: a flag that cannot be read is off, and the failure is logged.
 */
final class ContentGate
{
    public const FLAG = 'content.enabled';

    public function __construct(private readonly Flags $flags) {}

    /** The writer's side: the Content door, becoming a writer, sign-up. */
    public function writers(): bool
    {
        try {
            return $this->flags->active(self::FLAG);
        } catch (Throwable $e) {
            Log::error('flags.read_failed', ['flag' => self::FLAG, 'exception' => $e::class]);

            return false;
        }
    }

    /** The producer's side for one company (no company: off). */
    public function forCompany(?string $companyId): bool
    {
        if ($companyId === null) {
            return false;
        }
        try {
            return $this->flags->active(self::FLAG, $companyId);
        } catch (Throwable $e) {
            Log::error('flags.read_failed', ['flag' => self::FLAG, 'exception' => $e::class]);

            return false;
        }
    }

    /** Whether a notice may be shown or mailed: content notices follow their side; others always. */
    public function forNotice(string $type, ?string $aboutCompanyId): bool
    {
        if (! self::isContentNotice($type)) {
            return true;
        }

        return $aboutCompanyId === null ? $this->writers() : $this->forCompany($aboutCompanyId);
    }

    /**
     * A person's notices without the content ones whose side is off (H2a, H2b): a writer's notice (no
     * company) while the global value is off, a producer's while its company's value is off. Hidden,
     * never deleted: they come back as they were when the flag is on (H4).
     *
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query  the person's notifications
     * @return Builder<TModel>
     */
    public function visibleNotices(Builder $query, string $userId): Builder
    {
        $types = self::contentNoticeTypes();
        $writers = $this->writers();
        /** @var list<string> $closed */
        $closed = array_values(array_filter(
            DB::table('notifications')->where('user_id', $userId)->whereIn('type', $types)->whereNotNull('about_company_id')
                ->distinct()->pluck('about_company_id')->filter(fn (mixed $id): bool => is_string($id))->all(),
            fn (string $id): bool => ! $this->forCompany($id),
        ));
        if ($writers && $closed === []) {
            return $query;
        }

        return $query->whereNot(fn (Builder $hidden) => $hidden->whereIn('type', $types)->where(function (Builder $side) use ($writers, $closed): void {
            if (! $writers) {
                $side->orWhereNull('about_company_id');
            }
            if ($closed !== []) {
                $side->orWhereIn('about_company_id', $closed);
            }
        }));
    }

    /**
     * Whether content exists for the person anywhere (the global value, or any of their companies):
     * the notification settings list the content types only then.
     *
     * @param  list<string>  $companyIds
     */
    public function anywhere(array $companyIds): bool
    {
        if ($this->writers()) {
            return true;
        }
        foreach ($companyIds as $id) {
            if ($this->forCompany($id)) {
                return true;
            }
        }

        return false;
    }

    /** @return list<string> */
    public static function contentNoticeTypes(): array
    {
        return array_values(array_filter(array_map(fn (NotificationType $t): string => $t->value, NotificationType::cases()), fn (string $t): bool => str_starts_with($t, 'content_')));
    }

    public static function isContentNotice(string $type): bool
    {
        return str_starts_with($type, 'content_') && NotificationType::tryFrom($type) !== null;
    }
}
