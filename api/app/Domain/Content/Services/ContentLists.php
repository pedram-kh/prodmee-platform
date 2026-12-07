<?php

namespace App\Domain\Content\Services;

use App\Domain\Content\Models\ContentListOption;
use App\Domain\Content\Support\ListOption;
use App\Domain\Slate\Services\SlateLists;

/**
 * The formats and genres writers choose from (P4 run 3, V4, Pedram 2026-12-07). The built-in ones
 * are the Slate's (config) with their translated labels; the platform admin adds, renames, reorders
 * and hides options (ManageContentLists). Until a kind has rows it is the built-ins in config order;
 * a built-in with no row (added to the config later) comes after the rows. Nothing is deleted: a
 * hidden option is not offered for a new choice and stays, with its name, where it is used.
 *
 * Read by the story editor and Discover (through the API), the story and Discover requests, a deal's
 * project (V4e) and Sícala's content tools.
 */
final class ContentLists
{
    public const KINDS = ['format', 'genre'];

    /** @var array<string, list<ListOption>> */
    private array $memo = [];

    public function __construct(private readonly SlateLists $slate, private readonly Discover $discover) {}

    /** @return list<ListOption> every option of a kind, hidden ones included, in order */
    public function options(string $kind): array
    {
        if (isset($this->memo[$kind])) {
            return $this->memo[$kind];
        }
        $builtins = $this->builtinCodes($kind);
        $out = [];
        $seen = [];
        $rows = ContentListOption::query()->where('kind', $kind)->orderBy('position')->orderBy('code')->get();
        foreach ($rows as $row) {
            $out[] = new ListOption(
                $row->code,
                $row->name_en ?? $this->slate->label($kind, $row->code, 'en'),
                $row->name_es ?? $this->slate->label($kind, $row->code, 'es'),
                $row->builtin,
                $row->hidden_at !== null,
            );
            $seen[$row->code] = true;
        }
        foreach ($builtins as $code) {
            if (! isset($seen[$code])) {
                $out[] = new ListOption($code, $this->slate->label($kind, $code, 'en'), $this->slate->label($kind, $code, 'es'), true, false);
            }
        }

        return $this->memo[$kind] = $out;
    }

    /** @return list<string> every known code of a kind (a story may carry any of them) */
    public function codes(string $kind): array
    {
        return array_map(fn (ListOption $o) => $o->code, $this->options($kind));
    }

    /** @return list<string> the codes offered for a new choice */
    public function visibleCodes(string $kind): array
    {
        return array_values(array_map(fn (ListOption $o) => $o->code, array_filter($this->options($kind), fn (ListOption $o) => ! $o->hidden)));
    }

    public function find(string $kind, string $code): ?ListOption
    {
        foreach ($this->options($kind) as $option) {
            if ($option->code === $code) {
                return $option;
            }
        }

        return null;
    }

    /** An option's name in a language; an unknown code is shown as it is. */
    public function name(string $kind, ?string $code, ?string $locale): ?string
    {
        if ($code === null) {
            return null;
        }

        return $this->find($kind, $code)?->name($locale) ?? $code;
    }

    /** @return list<string> the codes used by a story on Discover now (Discover's filters show these too) */
    public function inUse(string $kind): array
    {
        $column = $kind === 'format' ? 'format' : 'genre';

        /** @var list<string> */
        return array_values(array_filter($this->discover->published()->whereNotNull('stories.'.$column)
            ->distinct()->orderBy('stories.'.$column)->pluck('stories.'.$column)->all(), 'is_string'));
    }

    /** Whether a code is one of the Slate's built-in codes (a deal's project takes only those, V4e). */
    public function isSlateCode(string $kind, string $code): bool
    {
        return in_array($code, $this->builtinCodes($kind), true);
    }

    /** @return list<string> */
    public function builtinCodes(string $kind): array
    {
        return $kind === 'format' ? $this->slate->formats() : $this->slate->genres();
    }

    public function forget(): void
    {
        $this->memo = [];
    }
}
