<?php

namespace App\Domain\Content\Actions;

use App\Domain\Content\Models\ContentListOption;
use App\Domain\Content\Services\ContentLists;
use App\Domain\Content\Support\ListOption;
use App\Domain\Platform\Services\Activity;
use App\Domain\Platform\Services\ActivityEvent;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * A platform admin's changes to the formats and genres writers choose from (P4 run 3, V4): add,
 * rename (English and Spanish), reorder, hide and show. Nothing is deleted. The first change of a
 * kind writes that kind's options as rows (the built-ins with null names), so the order and the
 * hidden state live in one place; this is the admin's action, never a migration. Each change runs
 * in one transaction under a lock on its kind, and is recorded on the platform log.
 */
final class ManageContentLists
{
    public const MAX_OPTIONS = 40;

    public function __construct(private readonly ContentLists $lists, private readonly Activity $activity) {}

    public function add(string $kind, string $nameEn, string $nameEs, string $actorId): ListOption
    {
        return $this->change($kind, function () use ($kind, $nameEn, $nameEs, $actorId): string {
            $rows = $this->rows($kind);
            if (count($rows) >= self::MAX_OPTIONS) {
                throw ValidationException::withMessages(['kind' => __('content.lists.too_many', ['max' => self::MAX_OPTIONS])]);
            }
            $this->ensureUnique($kind, $nameEn, $nameEs, null);
            $row = ContentListOption::query()->create([
                'kind' => $kind, 'code' => $this->newCode($kind, $nameEn), 'builtin' => false,
                'name_en' => $nameEn, 'name_es' => $nameEs, 'position' => count($rows),
                'created_by' => $actorId, 'updated_by' => $actorId,
            ]);
            $this->activity->platform(ActivityEvent::ContentListOptionAdded, $actorId, 'content_list_option', $row->id, ['kind' => $kind]);

            return $row->code;
        });
    }

    public function rename(string $kind, string $code, ?string $nameEn, ?string $nameEs, string $actorId): ListOption
    {
        return $this->change($kind, function () use ($kind, $code, $nameEn, $nameEs, $actorId): string {
            $row = $this->row($kind, $code);
            $current = $this->lists->find($kind, $code) ?? throw new NotFoundHttpException;
            $this->ensureUnique($kind, $nameEn ?? $current->nameEn, $nameEs ?? $current->nameEs, $code);
            $fields = [];
            if ($nameEn !== null && $nameEn !== $current->nameEn) {
                $row->name_en = $nameEn;
                $fields[] = 'name_en';
            }
            if ($nameEs !== null && $nameEs !== $current->nameEs) {
                $row->name_es = $nameEs;
                $fields[] = 'name_es';
            }
            if ($fields !== []) {
                $row->updated_by = $actorId;
                $row->save();
                $this->activity->platform(ActivityEvent::ContentListOptionRenamed, $actorId, 'content_list_option', $row->id, ['kind' => $kind, 'fields' => $fields]);
            }

            return $row->code;
        });
    }

    public function setHidden(string $kind, string $code, bool $hidden, string $actorId): ListOption
    {
        return $this->change($kind, function () use ($kind, $code, $hidden, $actorId): string {
            $row = $this->row($kind, $code);
            if (($row->hidden_at !== null) === $hidden) {
                return $row->code;
            }
            if ($hidden && ContentListOption::query()->where('kind', $kind)->whereNull('hidden_at')->count() <= 1) {
                throw ValidationException::withMessages(['hidden' => __('content.lists.last_visible')]);
            }
            $row->hidden_at = $hidden ? now() : null;
            $row->updated_by = $actorId;
            $row->save();
            $this->activity->platform($hidden ? ActivityEvent::ContentListOptionHidden : ActivityEvent::ContentListOptionShown, $actorId, 'content_list_option', $row->id, ['kind' => $kind]);

            return $row->code;
        });
    }

    /** @param  list<string>  $codes  every code of the kind, in the new order */
    public function reorder(string $kind, array $codes, string $actorId): void
    {
        $this->change($kind, function () use ($kind, $codes, $actorId): string {
            $rows = $this->rows($kind);
            $known = array_keys($rows);
            $given = array_values(array_unique($codes));
            sort($known);
            $sorted = $given;
            sort($sorted);
            if (count($given) !== count($codes) || $sorted !== $known) {
                throw ValidationException::withMessages(['codes' => __('content.lists.order_incomplete')]);
            }
            foreach ($codes as $position => $code) {
                $row = $rows[$code];
                if ($row->position !== $position) {
                    $row->position = $position;
                    $row->updated_by = $actorId;
                    $row->save();
                }
            }
            $this->activity->platform(ActivityEvent::ContentListReordered, $actorId, null, null, ['kind' => $kind]);

            return $codes[0] ?? '';
        });
    }

    /** @param  callable(): string  $write  returns the code it changed */
    private function change(string $kind, callable $write): ListOption
    {
        if (! in_array($kind, ContentLists::KINDS, true)) {
            throw new NotFoundHttpException;
        }
        $code = DB::transaction(function () use ($kind, $write): string {
            // One writer per kind at a time (two admins' first change would both write the built-ins).
            DB::select('SELECT pg_advisory_xact_lock(hashtext(?))', ['content_list_options:'.$kind]);
            $this->lists->forget();
            $this->materialise($kind);

            return $write();
        });
        $this->lists->forget();

        return $this->lists->find($kind, $code) ?? new ListOption($code, $code, $code, false, false);
    }

    /** The kind's options as rows, in their current order (the built-ins with null names). */
    private function materialise(string $kind): void
    {
        $existing = ContentListOption::query()->where('kind', $kind)->pluck('code')->all();
        foreach ($this->lists->options($kind) as $position => $option) {
            if (! in_array($option->code, $existing, true)) {
                ContentListOption::query()->create(['kind' => $kind, 'code' => $option->code, 'builtin' => true, 'position' => $position]);
            }
        }
        $this->lists->forget();
    }

    /** @return array<string, ContentListOption> by code, locked */
    private function rows(string $kind): array
    {
        $out = [];
        foreach (ContentListOption::query()->where('kind', $kind)->orderBy('position')->orderBy('code')->lockForUpdate()->get() as $row) {
            $out[$row->code] = $row;
        }

        return $out;
    }

    private function row(string $kind, string $code): ContentListOption
    {
        return ContentListOption::query()->where('kind', $kind)->where('code', $code)->lockForUpdate()->first() ?? throw new NotFoundHttpException;
    }

    /** Names are unique within a kind and a language, ignoring case (a writer must tell them apart). */
    private function ensureUnique(string $kind, string $nameEn, string $nameEs, ?string $except): void
    {
        $errors = [];
        foreach ($this->lists->options($kind) as $option) {
            if ($option->code === $except) {
                continue;
            }
            if (mb_strtolower($option->nameEn) === mb_strtolower($nameEn)) {
                $errors['nameEn'] = __('content.lists.name_taken');
            }
            if (mb_strtolower($option->nameEs) === mb_strtolower($nameEs)) {
                $errors['nameEs'] = __('content.lists.name_taken');
            }
        }
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
    }

    /** A code made from the English name: lower case, a–z, 0–9 and `_`, unique in the kind. */
    private function newCode(string $kind, string $nameEn): string
    {
        $base = substr(trim(Str::slug(Str::ascii($nameEn), '_'), '_'), 0, 20);
        $base = preg_replace('/[^a-z0-9_]/', '', $base) ?? '';
        if ($base === '') {
            $base = 'option';
        }
        $taken = array_merge($this->lists->codes($kind), ContentListOption::query()->where('kind', $kind)->pluck('code')->all());
        $code = $base;
        for ($n = 2; in_array($code, $taken, true); $n++) {
            $code = $base.'_'.$n;
        }

        return $code;
    }
}
