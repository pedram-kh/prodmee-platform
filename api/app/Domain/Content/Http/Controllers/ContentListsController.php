<?php

namespace App\Domain\Content\Http\Controllers;

use App\Domain\Content\Http\Resources\ContentListsResource;
use App\Domain\Content\Http\Resources\ContentListsView;
use App\Domain\Content\Services\ContentLists;

/**
 * The formats and genres (P4 run 3, V4) for any signed-in person: the story editor offers the visible
 * ones, Discover's filters the visible ones and those in use, and every screen names a story's format
 * and genre from here (a hidden option keeps its name). Platform vocabulary: nothing of a company.
 */
final class ContentListsController extends ContentController
{
    /** The formats and genres, in order, with their names in English and Spanish. */
    public function __invoke(ContentLists $lists): ContentListsResource
    {
        return new ContentListsResource(ContentListsView::of($lists));
    }
}
