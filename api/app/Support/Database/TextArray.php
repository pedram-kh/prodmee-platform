<?php

namespace App\Support\Database;

use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Database\Eloquent\Model;

/**
 * A Postgres text[] column as a PHP list of strings (03-DATA-MODEL: profiles.languages, skills).
 * Every element is written quoted and escaped; reading accepts Postgres's array output format.
 *
 * @implements CastsAttributes<list<string>, list<string>>
 */
final class TextArray implements CastsAttributes
{
    /** @return list<string> */
    public function get(Model $model, string $key, mixed $value, array $attributes): array
    {
        return is_string($value) ? self::parse($value) : [];
    }

    public function set(Model $model, string $key, mixed $value, array $attributes): string
    {
        $items = is_array($value) ? $value : [];

        return '{'.implode(',', array_map(fn (string $item) => '"'.addcslashes($item, '"\\').'"', $items)).'}';
    }

    /** @return list<string> */
    public static function parse(string $literal): array
    {
        $inner = substr(trim($literal), 1, -1);
        if ($inner === '') {
            return [];
        }
        $items = [];
        $current = '';
        $quoted = false;
        $length = strlen($inner);
        for ($i = 0; $i < $length; $i++) {
            $char = $inner[$i];
            if ($quoted) {
                if ($char === '\\' && $i + 1 < $length) {
                    $current .= $inner[++$i];
                } elseif ($char === '"') {
                    $quoted = false;
                } else {
                    $current .= $char;
                }
            } elseif ($char === '"') {
                $quoted = true;
            } elseif ($char === ',') {
                $items[] = $current;
                $current = '';
            } else {
                $current .= $char;
            }
        }
        $items[] = $current;

        return $items;
    }
}
