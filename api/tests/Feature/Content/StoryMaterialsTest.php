<?php

use App\Domain\Content\Models\StoryDocument;
use Illuminate\Support\Facades\Http;

use function Pest\Laravel\getJson;

/*
| P4 run 1, tenancy.md X13 (Clearance Q4): a story's materials for a producer. A gated material is
| listed with its lock and without its file facts, and gives no link (403 material_locked); a public
| one gives a 60-second link. The check runs on every request, so a switch to Gated stops new links at
| once. Only a published story's materials; a material of another story is 404. Run 2 adds the grant
| and the accepted deal.
*/

afterEach(fn () => clearStoragePrefixes('user-files/'));

/** @return array<string, string> a member's headers in a producer company */
function materialsProducer(): array
{
    $acme = makeCompany(['name' => 'Acme']);

    return actingInCompany(memberOf($acme, 'member'), $acme);
}

test('X13: the story page lists a public material unlocked and a gated one locked, without its file facts', function () {
    $writer = makeWriter();
    $story = makeStory($writer, [], 'available');
    $h = writerHeaders($writer);
    uploadMaterial($story, $h, pdfBytes(), 'One-pager', 'public', 'one_pager');
    uploadMaterial($story, $h, pdfBytes(3), 'Bible', 'gated', 'bible');
    $p = ['h' => materialsProducer()];

    /** @var list<array<string, mixed>> $materials */
    $materials = getJson("/api/v1/content/stories/{$story->id}", $p['h'])->assertOk()->json('data.materials');
    expect($materials)->toHaveCount(2)
        ->and($materials[0])->toMatchArray(['name' => 'One-pager', 'unlocked' => true, 'type' => 'application/pdf'])
        ->and($materials[1])->toMatchArray(['name' => 'Bible', 'visibility' => 'gated', 'unlocked' => false, 'type' => null, 'sizeBytes' => null, 'pages' => null]);
});

test('X13, Q4: a public material gives a 60-second link; a gated one 403 material_locked; another story\'s material 404', function () {
    $writer = makeWriter();
    $story = makeStory($writer, [], 'available');
    $other = makeStory($writer, ['title' => 'Other'], 'available');
    $h = writerHeaders($writer);
    uploadMaterial($story, $h, pdfBytes(), 'One-pager', 'public', 'one_pager');
    uploadMaterial($story, $h, pdfBytes(), 'Bible', 'gated', 'bible');
    [$public, $gated] = StoryDocument::query()->orderBy('position')->get()->all();
    $p = ['h' => materialsProducer()];

    $url = jsonString(getJson("/api/v1/content/stories/{$story->id}/documents/{$public->id}/link", $p['h'])->assertOk(), 'data.url');
    expect($url)->toContain('X-Amz-Expires=60')->and(Http::get($url)->body())->toStartWith('%PDF-');

    app('auth')->forgetGuards();
    getJson("/api/v1/content/stories/{$story->id}/documents/{$gated->id}/link", $p['h'])->assertForbidden()->assertJsonPath('error.code', 'material_locked');
    app('auth')->forgetGuards();
    getJson("/api/v1/content/stories/{$other->id}/documents/{$public->id}/link", $p['h'])->assertNotFound();
});

test('Q4: the check runs on every request: a material switched to Gated stops giving links at once', function () {
    $writer = makeWriter();
    $story = makeStory($writer, [], 'available');
    uploadMaterial($story, writerHeaders($writer), pdfBytes(), 'One-pager', 'public');
    $doc = StoryDocument::query()->sole();
    $p = ['h' => materialsProducer()];

    getJson("/api/v1/content/stories/{$story->id}/documents/{$doc->id}/link", $p['h'])->assertOk();
    $doc->forceFill(['visibility' => 'gated'])->save();
    app('auth')->forgetGuards();
    getJson("/api/v1/content/stories/{$story->id}/documents/{$doc->id}/link", $p['h'])->assertForbidden();
});

test('a withdrawn story\'s public material gives no link', function () {
    $writer = makeWriter();
    $story = makeStory($writer, [], 'available');
    uploadMaterial($story, writerHeaders($writer), pdfBytes(), 'One-pager', 'public');
    $doc = StoryDocument::query()->sole();
    $story->forceFill(['status' => 'withdrawn', 'withdrawn_at' => now(), 'withdrawn_by' => $writer->user_id])->save();

    getJson("/api/v1/content/stories/{$story->id}/documents/{$doc->id}/link", materialsProducer())->assertNotFound();
});
