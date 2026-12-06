<?php

use App\Domain\Content\Enums\StoryStatus;
use App\Domain\Content\Models\Story;
use App\Domain\Content\Models\WriterProfile;
use App\Domain\Identity\Models\User;
use Illuminate\Testing\TestResponse;
use Laravel\Pennant\Feature;
use Symfony\Component\HttpFoundation\Response;

/*
| P4 (content, run 1): helpers for the writer's side and Discover.
*/

/**
 * A person with a writer persona (an account first, as sign-up or "Become a writer" makes it).
 *
 * @param  array<string, mixed>  $userAttributes
 */
function makeWriter(string $penName = 'Ana Pen', array $userAttributes = [], string $status = 'active'): WriterProfile
{
    $user = User::factory()->create($userAttributes);

    return WriterProfile::query()->create(['user_id' => $user->id, 'pen_name' => $penName, 'status' => $status]);
}

function writerUser(WriterProfile $writer): User
{
    return User::query()->findOrFail($writer->user_id);
}

/** @return array<string, string> */
function writerHeaders(WriterProfile $writer): array
{
    return signedInHeaders(writerUser($writer));
}

/**
 * A story straight in the table (the API's own path is tested in StoryLifecycleTest).
 *
 * @param  array<string, mixed>  $attributes
 */
function makeStory(WriterProfile $writer, array $attributes = [], string $status = 'draft'): Story
{
    $story = new Story([
        'writer_id' => $writer->id,
        'title' => 'The Border',
        'logline' => 'Two smugglers fall for each other.',
        'format' => 'series',
        'language' => 'es',
        ...array_intersect_key($attributes, array_flip((new Story)->getFillable())),
    ]);
    $story->save();
    if ($status !== 'draft') {
        $story->forceFill([
            'status' => $status,
            'published_at' => now(),
            ...($status === StoryStatus::Withdrawn->value ? ['withdrawn_at' => now(), 'withdrawn_by' => $writer->user_id] : []),
        ])->save();
    }

    return $story->refresh();
}

function signupOn(): void
{
    Feature::for(null)->activate('signup.open');
    Feature::flushCache();
}

/**
 * Uploads a material to a story through the writer's routes; returns the confirm's answer.
 *
 * @param  array<string, string>  $headers
 * @return TestResponse<Response>
 */
function uploadMaterial(Story $story, array $headers, string $bytes, string $name = 'Pilot script', string $visibility = 'public', string $kind = 'script', string $type = 'application/pdf'): TestResponse
{
    app('auth')->forgetGuards();
    $ticket = Pest\Laravel\postJson("/api/v1/me/stories/{$story->id}/documents/uploads", ['contentType' => $type, 'sizeBytes' => strlen($bytes), 'name' => 'pilot.pdf'], $headers);
    if ($ticket->status() !== 201) {
        return $ticket;
    }
    /** @var array<string, string> $fields */
    $fields = $ticket->json('data.fields');
    expect(postUploadForm(jsonString($ticket, 'data.url'), $fields, $bytes, $type))->toBe(204);
    app('auth')->forgetGuards();

    return Pest\Laravel\postJson("/api/v1/me/stories/{$story->id}/documents/uploads/".jsonString($ticket, 'data.id').'/confirm', ['name' => $name, 'kind' => $kind, 'visibility' => $visibility], $headers);
}

/**
 * The titles Discover lists for a person in a company.
 *
 * @param  array<string, string>  $headers
 * @return list<string>
 */
function discoverTitles(array $headers, string $query = ''): array
{
    app('auth')->forgetGuards();
    $titles = [];
    foreach ((array) Pest\Laravel\getJson('/api/v1/content/stories'.($query === '' ? '' : '?'.$query), $headers)->assertOk()->json('data') as $card) {
        assert(is_array($card) && is_string($card['title']));
        $titles[] = $card['title'];
    }
    sort($titles);

    return $titles;
}
