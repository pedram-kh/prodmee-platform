<?php

namespace App\Domain\Content\Http\Resources;

use App\Domain\Content\Support\ListOption;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The formats and genres (P4 run 3, V4), every option in order: its code, English and Spanish name,
 * whether it is built in, hidden (not offered for a new choice) and in use by a story on Discover.
 *
 * @property-read ContentListsView $resource
 */
final class ContentListsResource extends JsonResource
{
    /**
     * @return array{formats: list<array{code: string, nameEn: string, nameEs: string, builtin: bool, hidden: bool, inUse: bool}>, genres: list<array{code: string, nameEn: string, nameEs: string, builtin: bool, hidden: bool, inUse: bool}>}
     */
    public function toArray(Request $request): array
    {
        return [
            'formats' => self::items($this->resource->formats, $this->resource->formatsInUse),
            'genres' => self::items($this->resource->genres, $this->resource->genresInUse),
        ];
    }

    /**
     * @param  list<ListOption>  $options
     * @param  list<string>  $inUse
     * @return list<array{code: string, nameEn: string, nameEs: string, builtin: bool, hidden: bool, inUse: bool}>
     */
    private static function items(array $options, array $inUse): array
    {
        $out = [];
        foreach ($options as $option) {
            $i = ContentListItemView::of($option, in_array($option->code, $inUse, true));
            $out[] = [
                'code' => $i->code,
                'nameEn' => $i->nameEn,
                'nameEs' => $i->nameEs,
                'builtin' => $i->builtin,
                'hidden' => $i->hidden,
                'inUse' => $i->inUse,
            ];
        }

        return $out;
    }
}
