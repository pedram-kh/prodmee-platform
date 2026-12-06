<?php

use App\Domain\Content\Actions\WriterWrite;
use App\Domain\Content\Models\Offer;
use App\Domain\Content\Models\OfferMessage;
use App\Domain\Content\Models\Story;
use App\Domain\Content\Models\StoryAccessRequest;
use App\Domain\Content\Models\WriterProfile;
use App\Domain\Platform\Models\CompanyActivity;
use App\Domain\Slate\Models\Project;
use App\Domain\Slate\Models\ProjectComment;
use App\Domain\Slate\Models\ProjectMember;
use App\Domain\Tenancy\Models\Company;
use App\Support\Tenancy\CompanyMismatch;
use App\Support\Tenancy\CurrentCompany;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;

/*
| Setter S10 (P4 run 2, Clearance Q1; tenancy.md S10): a writer's write into a company. Entered only
| by WriterWrite, inside a transaction, with no current company before it; role 'writer' (no
| internal check accepts it). Inside it only `offers`, `offer_messages`, `story_access_requests`,
| `projects`, `project_members` and `company_activity` may be written, only rows of its story, one
| project at most and people only on that project; nested setters are refused.
*/

/** @return array{0: WriterProfile, 1: Story, 2: Company, 3: string, 4: Story} */
function setterWorld(): array
{
    [$writer, $story, $acme, $owner, $h] = dealWorld();
    $id = makeOfferVia($story, $h);
    $other = makeStory($writer, ['title' => 'Other'], 'available');
    makeOfferVia($other, $h);

    return [$writer, $story, $acme, $id, $other];
}

/** @param  Closure(): mixed  $write */
function inWriter(WriterProfile $writer, string $companyId, string $storyId, Closure $write): mixed
{
    return DB::transaction(fn () => app(WriterWrite::class)->run($companyId, $writer, $storyId, $write));
}

test('inside S10: the company is the offer\'s, the role is writer, no membership; restored afterwards', function () {
    [$writer, $story, $acme] = setterWorld();
    $seen = inWriter($writer, $acme->id, $story->id, fn () => [app(CurrentCompany::class)->id(), app(CurrentCompany::class)->role(), app(CurrentCompany::class)->membershipId(), app(CurrentCompany::class)->userId()]);

    expect($seen)->toBe([$acme->id, 'writer', null, $writer->user_id])
        ->and(app(CurrentCompany::class)->id())->toBeNull()
        ->and(app(CurrentCompany::class)->writerStoryId())->toBeNull();
});

test('a row of its own story may be written; a row of another story is refused', function () {
    [$writer, $story, $acme, $id, $other] = setterWorld();
    inWriter($writer, $acme->id, $story->id, fn () => Offer::query()->findOrFail($id)->forceFill(['status' => 'awaiting_producer'])->save());
    expect(offerStatus($id, $acme))->toBe('awaiting_producer');

    $otherOffer = inCompany($acme, fn () => Offer::query()->where('story_id', $other->id)->sole());
    expect(fn () => inWriter($writer, $acme->id, $story->id, fn () => Offer::query()->findOrFail($otherOffer->id)->forceFill(['status' => 'declined'])->save()))
        ->toThrow(CompanyMismatch::class)
        ->and(fn () => inWriter($writer, $acme->id, $story->id, fn () => OfferMessage::query()->create(['offer_id' => $otherOffer->id, 'side' => 'writer', 'kind' => 'counter'])))
        ->toThrow(CompanyMismatch::class)
        ->and(fn () => inWriter($writer, $acme->id, $story->id, fn () => StoryAccessRequest::query()->create(['story_id' => $other->id, 'acknowledged_at' => now()])))
        ->toThrow(CompanyMismatch::class)
        ->and(offerStatus($otherOffer->id, $acme))->toBe('awaiting_writer');
});

test('a table outside the list is refused, by a model write and by a bulk write', function () {
    [$writer, $story, $acme] = setterWorld();
    $project = makeProject($acme);

    expect(fn () => inWriter($writer, $acme->id, $story->id, fn () => ProjectComment::query()->create(['project_id' => $project->id, 'user_id' => $writer->user_id, 'body' => 'Hi'])))
        ->toThrow(CompanyMismatch::class)
        ->and(fn () => inWriter($writer, $acme->id, $story->id, fn () => ProjectComment::query()->where('project_id', $project->id)->delete()))
        ->toThrow(CompanyMismatch::class);
});

test('an existing project is never written; one project at most, carrying the story; people only on it', function () {
    [$writer, $story, $acme] = setterWorld();
    $existing = makeProject($acme, ['title' => 'Theirs']);

    expect(fn () => inWriter($writer, $acme->id, $story->id, fn () => Project::query()->findOrFail($existing->id)->forceFill(['title' => 'Mine'])->save()))
        ->toThrow(CompanyMismatch::class)
        ->and(fn () => inWriter($writer, $acme->id, $story->id, function () use ($story) {
            $a = new Project(['title' => 'A', 'format' => 'series']);
            $a->forceFill(['story_id' => $story->id, 'stage' => 'development', 'stage_changed_at' => now()])->save();
            $b = new Project(['title' => 'B', 'format' => 'series']);
            $b->forceFill(['story_id' => $story->id, 'stage' => 'development', 'stage_changed_at' => now()])->save();
        }))->toThrow(CompanyMismatch::class)
        ->and(fn () => inWriter($writer, $acme->id, $story->id, fn () => ProjectMember::query()->create(['project_id' => $existing->id, 'user_id' => $writer->user_id])))
        ->toThrow(CompanyMismatch::class)
        ->and(inCompany($acme, fn () => Project::query()->findOrFail($existing->id)->title))->toBe('Theirs');
});

test('nesting and other setters are refused inside S10; S10 needs no company before it (the transaction rule is checked first in WriterWrite; tests run inside one)', function () {
    [$writer, $story, $acme] = setterWorld();
    $current = app(CurrentCompany::class);

    expect(fn () => inWriter($writer, $acme->id, $story->id, fn () => $current->runAs($acme->id, fn () => null)))->toThrow(LogicException::class)
        ->and(fn () => inWriter($writer, $acme->id, $story->id, fn () => inWriter($writer, $acme->id, $story->id, fn () => null)))->toThrow(LogicException::class)
        ->and(fn () => inWriter($writer, $acme->id, $story->id, fn () => $current->asPublicReader($acme->id, fn () => null)))->toThrow(LogicException::class)
        ->and(fn () => inCompany($acme, fn () => inWriter($writer, $acme->id, $story->id, fn () => null)))->toThrow(CompanyMismatch::class);
});

test('BR: S10 entered for a company other than the offer\'s finds nothing to write', function () {
    [$writer, $story, $acme, $id] = setterWorld();
    $other = makeCompany(['name' => 'Other']);

    expect(fn () => inWriter($writer, $other->id, $story->id, fn () => Offer::query()->findOrFail($id)))->toThrow(ModelNotFoundException::class)
        ->and(inCompany($other, fn () => CompanyActivity::query()->count()))->toBe(0);
});
