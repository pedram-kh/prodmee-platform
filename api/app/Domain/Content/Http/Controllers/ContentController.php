<?php

namespace App\Domain\Content\Http\Controllers;

use App\Domain\Content\Models\Story;
use App\Domain\Content\Models\WriterProfile;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/** What the Content controllers share (P4). */
abstract class ContentController extends Controller
{
    protected static function actorId(Request $request): string
    {
        $id = $request->user()?->getAuthIdentifier();
        assert(is_string($id));

        return $id;
    }

    /** The signed-in writer (EnsureWriter). */
    protected static function writer(Request $request): WriterProfile
    {
        $writer = $request->attributes->get('writer');
        assert($writer instanceof WriterProfile);

        return $writer;
    }

    /** One of the writer's own stories, or 404 (another writer's story is never found). */
    protected static function ownStory(Request $request, string $id): Story
    {
        $writer = self::writer($request);
        $story = Story::query()->where('writer_id', $writer->id)->whereKey($id)->first() ?? throw new NotFoundHttpException;
        $story->setRelation('writer', $writer);

        return $story;
    }
}
