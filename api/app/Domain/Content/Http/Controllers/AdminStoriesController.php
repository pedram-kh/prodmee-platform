<?php

namespace App\Domain\Content\Http\Controllers;

use App\Domain\Content\Actions\ModerateStories;
use App\Domain\Content\Enums\StoryStatus;
use App\Domain\Content\Exceptions\StoryNotPublished;
use App\Domain\Content\Exceptions\StoryNotWithdrawn;
use App\Domain\Content\Http\Requests\UnpublishRequest;
use App\Domain\Content\Http\Resources\AdminStoryResource;
use App\Domain\Content\Models\Story;
use App\Domain\Content\Services\Discover;
use App\Support\Api\Attributes\ApiErrors;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * The admin console's Stories (P4, P10 = A): published and withdrawn stories (never drafts), by
 * title or pen name, newest first; unpublish with a reason; republish a story Prodmee unpublished.
 * Never a material, a request or a thread.
 */
final class AdminStoriesController extends ContentController
{
    public function __construct(private readonly ModerateStories $moderate) {}

    /** Published and withdrawn stories; `q` matches the title or the pen name; `status` filters. */
    public function index(Request $request): AnonymousResourceCollection
    {
        $request->validate([
            'q' => ['sometimes', 'nullable', 'string', 'max:200'],
            'status' => ['sometimes', 'nullable', 'string', 'in:available,negotiating,optioned,withdrawn'],
        ]);
        $q = $request->string('q')->trim()->toString();
        $status = $request->string('status')->toString();
        $query = Story::query()->with('writer')->where('status', '!=', StoryStatus::Draft->value)
            ->when($status !== '', fn (Builder $b) => $b->where('status', $status))
            ->when($q !== '', function (Builder $b) use ($q): void {
                $like = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $q).'%';
                $b->where(fn (Builder $w) => $w->where('title', 'ilike', $like)
                    ->orWhereHas('writer', fn (Builder $p) => $p->where('pen_name', 'ilike', $like)));
            })
            ->orderByDesc('published_at')->orderByDesc('id');

        return AdminStoryResource::collection($query->cursorPaginate(Discover::PER_PAGE));
    }

    /** Take a published story off Discover, with the reason the writer will see. */
    #[ApiErrors(StoryNotPublished::class)]
    public function unpublish(UnpublishRequest $request, string $story): AdminStoryResource
    {
        $found = Story::query()->with('writer')->whereKey($story)->where('status', '!=', StoryStatus::Draft->value)->first() ?? throw new NotFoundHttpException;

        return new AdminStoryResource($this->moderate->unpublish($found, self::actorId($request), $request->reason()));
    }

    /** Publish again a story Prodmee unpublished. */
    #[ApiErrors(StoryNotWithdrawn::class)]
    public function republish(Request $request, string $story): AdminStoryResource
    {
        $found = Story::query()->with('writer')->whereKey($story)->where('status', '!=', StoryStatus::Draft->value)->first() ?? throw new NotFoundHttpException;

        return new AdminStoryResource($this->moderate->republish($found, self::actorId($request)));
    }
}
