<?php

namespace App\Domain\Content\Http\Controllers;

use App\Domain\Content\Enums\WriterStatus;
use App\Domain\Content\Http\Requests\WriterRequest;
use App\Domain\Content\Http\Resources\WriterResource;
use App\Domain\Content\Models\WriterProfile;
use App\Domain\Content\Services\WriterExists;
use App\Domain\Content\Services\Writers;
use App\Domain\Platform\Services\Activity;
use App\Domain\Platform\Services\ActivityEvent;
use App\Support\Api\Attributes\ApiErrors;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * The writer persona (P4): a signed-in person becomes a writer (pen name, representation); a writer
 * reads and changes theirs, or pauses it (their stories leave Discover, Clearance Q5).
 */
final class WriterController extends ContentController
{
    /** Become a writer: the Content door opens. */
    #[ApiErrors(WriterExists::class)]
    public function store(WriterRequest $request, Writers $writers): JsonResponse
    {
        $id = DB::transaction(fn () => $writers->create(
            self::actorId($request),
            $request->string('penName')->toString(),
            is_string($r = $request->input('representation')) ? $r : null,
            'profile',
        ));

        return (new WriterResource(WriterProfile::query()->findOrFail($id)))->response()->setStatusCode(201);
    }

    /** Your writer persona. */
    public function show(Request $request): WriterResource
    {
        return new WriterResource(self::writer($request));
    }

    /** Change your pen name or representation, or pause your writer persona. */
    public function update(WriterRequest $request, Activity $activity): WriterResource
    {
        $writer = self::writer($request);
        DB::transaction(function () use ($request, $writer, $activity): void {
            if ($request->has('penName')) {
                $writer->pen_name = $request->string('penName')->toString();
            }
            if ($request->has('representation')) {
                $r = $request->input('representation');
                $writer->representation = is_string($r) ? $r : null;
            }
            if ($request->has('status')) {
                $writer->status = WriterStatus::from($request->string('status')->toString());
            }
            $fields = array_map(fn (string $c) => $c === 'pen_name' ? 'pen_name' : $c, array_keys($writer->getDirty()));
            if ($fields !== []) {
                $writer->save();
                $activity->account(ActivityEvent::WriterUpdated, $writer->user_id, $writer->user_id, ['fields' => array_values(array_intersect($fields, ['pen_name', 'representation', 'status']))]);
            }
        });

        return new WriterResource($writer);
    }
}
