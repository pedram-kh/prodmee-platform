<?php

namespace App\Domain\Content\Http\Controllers;

use App\Domain\Content\Actions\ManageContentLists;
use App\Domain\Content\Http\Requests\ContentListChangeRequest;
use App\Domain\Content\Http\Requests\ContentListOptionRequest;
use App\Domain\Content\Http\Resources\ContentListsResource;
use App\Domain\Content\Http\Resources\ContentListsView;
use App\Domain\Content\Services\ContentLists;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * The admin console's Content lists (P4 run 3, V4, Pedram 2026-12-07): the formats and genres writers
 * choose from. Add, rename (English and Spanish), reorder, hide and show; nothing is deleted. Every
 * change is on the platform log. Each answer is both lists as they now are.
 */
final class AdminContentListsController extends ContentController
{
    public function __construct(private readonly ManageContentLists $manage, private readonly ContentLists $lists) {}

    /** Both lists, hidden options included. */
    public function index(): ContentListsResource
    {
        return $this->current();
    }

    /** Add a format or genre (both names). */
    public function store(ContentListOptionRequest $request): JsonResponse
    {
        $this->manage->add($request->kind(), (string) $request->nameEn(), (string) $request->nameEs(), self::actorId($request));

        return $this->current()->response()->setStatusCode(201);
    }

    /**
     * Rename an option, or hide or show it.
     *
     * @throws NotFoundHttpException no such option
     */
    public function update(ContentListChangeRequest $request, string $kind, string $code): ContentListsResource
    {
        $actor = self::actorId($request);
        if ($request->nameEn() !== null || $request->nameEs() !== null) {
            $this->manage->rename($kind, $code, $request->nameEn(), $request->nameEs(), $actor);
        }
        if ($request->hidden() !== null) {
            $this->manage->setHidden($kind, $code, $request->hidden(), $actor);
        }

        return $this->current();
    }

    /**
     * Put a list in a new order: every code of the kind, once.
     *
     * @throws NotFoundHttpException no such list
     */
    public function order(Request $request, string $kind): ContentListsResource
    {
        $request->validate(['codes' => ['required', 'array', 'min:1', 'max:'.ManageContentLists::MAX_OPTIONS], 'codes.*' => ['required', 'string', 'max:24']]);
        $codes = array_values(array_filter((array) $request->input('codes'), 'is_string'));
        $this->manage->reorder($kind, $codes, self::actorId($request));

        return $this->current();
    }

    private function current(): ContentListsResource
    {
        $this->lists->forget();

        return new ContentListsResource(ContentListsView::of($this->lists));
    }
}
