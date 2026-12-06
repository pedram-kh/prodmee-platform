<?php

namespace App\Domain\Content\Http\Controllers;

use App\Domain\Content\Actions\ManageStories;
use App\Domain\Content\Exceptions\StoryNotEditable;
use App\Domain\Content\Exceptions\StoryNotPublishable;
use App\Domain\Content\Exceptions\StoryNotPublished;
use App\Domain\Content\Http\Requests\StoryRequest;
use App\Domain\Content\Http\Resources\StoryResource;
use App\Domain\Content\Models\Story;
use App\Domain\Content\Services\WriterRequests;
use App\Support\Api\Attributes\ApiErrors;
use App\Support\Api\RateLimited;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * A writer's own stories (P4, run 1): drafts, published and withdrawn, newest first. Another
 * writer's story is never found (404).
 */
final class MyStoriesController extends ContentController
{
    public function __construct(private readonly ManageStories $stories, private readonly WriterRequests $requests) {}

    /** Your stories, newest first. */
    public function index(Request $request): AnonymousResourceCollection
    {
        $writer = self::writer($request);
        $list = Story::query()->where('writer_id', $writer->id)->orderByDesc('created_at')->limit(200)->get();
        $list->each(fn (Story $s) => $s->setRelation('writer', $writer));
        $interest = $this->requests->interest($writer, array_values($list->map(fn (Story $s) => $s->id)->all()));
        $list->each(function (Story $s) use ($interest): void {
            $s->interestCount = $interest[$s->id] ?? 0;
        });

        return StoryResource::collection($list);
    }

    /** Start a story (a draft). */
    public function store(StoryRequest $request): JsonResponse
    {
        $story = $this->stories->create(self::writer($request), $request->fields());
        $story->setRelation('writer', self::writer($request));

        return (new StoryResource($story))->response()->setStatusCode(201);
    }

    /** One of your stories. */
    public function show(Request $request, string $story): StoryResource
    {
        $found = self::ownStory($request, $story);
        $found->interestCount = $this->requests->interest(self::writer($request), [$found->id])[$found->id] ?? 0;

        return new StoryResource($found);
    }

    /** Change a story's fields (not while it is under option or withdrawn by Prodmee). */
    #[ApiErrors(StoryNotEditable::class)]
    public function update(StoryRequest $request, string $story): StoryResource
    {
        $found = self::ownStory($request, $story);
        $saved = $this->stories->update(self::writer($request), $found, $request->fields());
        $saved->setRelation('writer', self::writer($request));

        return new StoryResource($saved);
    }

    /** Publish a draft (or a story you withdrew): it appears on Discover for every company. */
    #[ApiErrors(StoryNotEditable::class, StoryNotPublishable::class, RateLimited::class)]
    public function publish(Request $request, string $story): StoryResource
    {
        $saved = $this->stories->publish(self::writer($request), self::ownStory($request, $story));
        $saved->setRelation('writer', self::writer($request));

        return new StoryResource($saved);
    }

    /** Withdraw a published story from Discover. */
    #[ApiErrors(StoryNotPublished::class)]
    public function withdraw(Request $request, string $story): StoryResource
    {
        $saved = $this->stories->withdraw(self::writer($request), self::ownStory($request, $story));
        $saved->setRelation('writer', self::writer($request));

        return new StoryResource($saved);
    }
}
