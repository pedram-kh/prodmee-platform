<?php

use App\Domain\Identity\Models\User;
use App\Domain\Platform\Models\CompanyActivity;
use App\Domain\Platform\Models\CompanyFile;
use App\Domain\Sicala\Conversations\SystemPrompt;
use App\Domain\Sicala\Conversations\ToolExecutor;
use App\Domain\Sicala\Models\CompanyToolRun;
use App\Domain\Sicala\Models\ConversationFile;
use App\Domain\Sicala\Provider\ProviderRequest;
use App\Domain\Slate\Models\ProjectDocument;
use App\Domain\Tenancy\Models\Company;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

use function Pest\Laravel\getJson;
use function Pest\Laravel\postJson;

/*
| P2-06 C-S5 (D-C3, QC1 = A, QC2 = B, DC-4; tenancy.md P2-06): files dropped into a company Sícala
| conversation. Checked as uploads are; seen only by the conversation's owner; read by Sícala in a
| message; filed into a project by place_file (copied and verified in the company; processed again
| into a partner's shared project through S7); removed after 30 days if never filed.
*/

afterEach(function () {
    clearStoragePrefixes('company-files/');
    Carbon::setTestNow();
});

/**
 * place_file as the confirm route runs it: checked again (with the conversation), then run.
 *
 * @param  array<string, mixed>  $input
 * @return array<string, mixed>
 */
function placeFile(User $user, Company $company, string $conversation, array $input): array
{
    return asMemberOf($company, $user, function () use ($user, $company, $conversation, $input): array {
        $context = toolContext($user, $company)->inConversation($conversation);
        $executor = app(ToolExecutor::class);
        $check = $executor->check('place_file', $input, $context);

        return $check['ok'] ? $executor->run($check['tool'], $check['arguments'], $context) + ['summary' => $check['tool']->summary($check['arguments'], $context)] : $check;
    });
}

test('a file dropped into a conversation is checked and listed for its owner only; 30 days to file it', function () {
    sicalaReady();
    $acme = makeCompany();
    $ana = memberOf($acme, 'member');
    $olga = memberOf($acme, 'owner');
    $h = actingInCompany($ana, $acme);
    $conversation = sicalaConversation($h, '/api/v1/company/sicala');

    $id = chatUpload($h, $conversation, pdfWithPages([pageText(1)]));

    app('auth')->forgetGuards();
    expect(getJson("/api/v1/company/sicala/conversations/{$conversation}/files", $h)->assertOk()->json('data'))->toBe([[
        'id' => $id, 'name' => 'notes.pdf', 'mimeType' => 'application/pdf', 'sizeBytes' => strlen(pdfWithPages([pageText(1)])), 'pages' => 1,
        'status' => 'ready', 'reading' => 'text', 'filed' => false, 'removedOn' => now()->addDays(30)->toDateString(),
    ]]);
    // Another member of the same company: the conversation is not theirs (404 everywhere).
    app('auth')->forgetGuards();
    getJson("/api/v1/company/sicala/conversations/{$conversation}/files", actingInCompany($olga, $acme))->assertNotFound();
    app('auth')->forgetGuards();
    postJson("/api/v1/company/sicala/conversations/{$conversation}/files", ['contentType' => 'application/pdf', 'sizeBytes' => 10], actingInCompany($olga, $acme))->assertNotFound();
    // A video is never a chat file; a file that is not what it says is rejected by the checks.
    app('auth')->forgetGuards();
    postJson("/api/v1/company/sicala/conversations/{$conversation}/files", ['contentType' => 'video/mp4', 'sizeBytes' => 10], $h)->assertStatus(422);
    $fake = chatUpload($h, $conversation, '%PDF-1.4 but nothing else', 'application/pdf', 'fake.pdf');
    expect(inCompany($acme, fn () => CompanyFile::query()->findOrFail($fake)->status->value))->toBe('rejected');
});

test('a message with fileIds sends the file to Sícala as an attached document; another conversation\'s file is refused', function () {
    $fake = sicalaReady()->queue(['blocks' => [['text' => 'Read it.']]]);
    $acme = makeCompany();
    $ana = memberOf($acme, 'member');
    $h = actingInCompany($ana, $acme);
    $conversation = sicalaConversation($h, '/api/v1/company/sicala');
    $other = sicalaConversation($h, '/api/v1/company/sicala');
    $id = chatUpload($h, $conversation, pdfWithPages([pageText(1)]), name: 'treatment.pdf');
    $elsewhere = chatUpload($h, $other, pdfWithPages([pageText(2)]), name: 'other.pdf');

    app('auth')->forgetGuards();
    postJson("/api/v1/company/sicala/conversations/{$conversation}/messages", ['text' => 'Summarise it', 'fileIds' => [$elsewhere]], $h)->assertStatus(422);
    app('auth')->forgetGuards();
    postJson("/api/v1/company/sicala/conversations/{$conversation}/messages", ['text' => 'Summarise it', 'fileIds' => [$id]], $h)->assertOk()->streamedContent();

    $sent = (string) json_encode($fake->requests[0]->messages);
    expect($sent)->toContain('Attached document: treatment.pdf')->toContain('Page 1 The keeper')
        ->and(str_contains($sent, 'prodmee_document'))->toBeFalse();
});

test('place_file into the person\'s project: a verified copy, ready at once, in the collection; the chat file is marked filed', function () {
    sicalaReady();
    $acme = makeCompany();
    $ana = memberOf($acme, 'member', ['locale' => 'en']);
    $project = makeProject($acme, ['title' => 'Faro', 'people' => [$ana]]);
    $h = actingInCompany($ana, $acme);
    $conversation = sicalaConversation($h, '/api/v1/company/sicala');
    $id = chatUpload($h, $conversation, pdfWithPages([pageText(1)]), name: 'treatment.pdf');

    $result = placeFile($ana, $acme, $conversation, ['fileId' => $id, 'projectId' => $project->id, 'collection' => 'scripts', 'label' => 'Treatment v1']);
    expect($result['ok'])->toBeTrue()
        ->and($result['summary'])->toBe(['file' => 'treatment.pdf', 'project' => 'Faro', 'collection' => 'Scripts', 'label' => 'Treatment v1']);

    [$doc, $copy, $source, $link] = inCompany($acme, fn () => [
        ProjectDocument::query()->sole(),
        CompanyFile::query()->where('collection', 'project_document')->sole(),
        CompanyFile::query()->findOrFail($id),
        ConversationFile::query()->where('file_id', $id)->sole(),
    ]);
    expect([$doc->collection, $doc->label, $doc->file_id])->toBe(['scripts', 'Treatment v1', $copy->id])
        ->and([$copy->status->value, $copy->checksum, $copy->meta['text'] ?? null])->toBe(['ready', $source->checksum, 'text'])
        ->and($link->filed_at)->not->toBeNull()
        ->and(inCompany($acme, fn () => CompanyActivity::query()->where('event', 'project.document_added')->count()))->toBe(1);
});

test('place_file refuses another conversation\'s file, a collection the type does not fit, a project the person cannot see', function () {
    sicalaReady();
    $acme = makeCompany();
    $ana = memberOf($acme, 'member');
    $project = makeProject($acme, ['people' => [$ana]]);
    $hidden = makeProject($acme);
    $h = actingInCompany($ana, $acme);
    $conversation = sicalaConversation($h, '/api/v1/company/sicala');
    $other = sicalaConversation($h, '/api/v1/company/sicala');
    $csv = chatUpload($h, $conversation, "a,b\n1,2\n", 'text/csv', 'figures.csv');
    $pdf = chatUpload($h, $other, pdfWithPages([pageText(1)]));

    expect(placeFile($ana, $acme, $conversation, ['fileId' => $pdf, 'projectId' => $project->id, 'collection' => 'scripts'])['error'])->toBe('file_not_found')
        ->and(placeFile($ana, $acme, $conversation, ['fileId' => $csv, 'projectId' => $project->id, 'collection' => 'scripts'])['error'])->toBe('wrong_type')
        ->and(placeFile($ana, $acme, $conversation, ['fileId' => $csv, 'projectId' => $hidden->id, 'collection' => 'budget'])['error'])->toBe('not_found')
        ->and(inCompany($acme, fn () => ProjectDocument::query()->count()))->toBe(0);
});

test('a partner with edit files into the shared project through S7: the owner\'s file, processed again; the partner\'s chat file untouched', function () {
    sicalaReady();
    $acme = makeCompany(['name' => 'Acme']);
    $beta = makeCompany(['name' => 'Beta Studio']);
    $bea = memberOf($beta, 'owner');
    $project = makeProject($acme, ['title' => 'The Border']);
    makePartnership($project, $beta, 'edit');
    $h = actingInCompany($bea, $beta);
    $conversation = sicalaConversation($h, '/api/v1/company/sicala');
    $id = chatUpload($h, $conversation, pdfWithPages([pageText(1)]), name: 'notes.pdf');

    expect(placeFile($bea, $beta, $conversation, ['fileId' => $id, 'projectId' => $project->id, 'collection' => 'general'])['ok'])->toBeTrue();

    [$doc, $copy] = inCompany($acme, fn () => [ProjectDocument::query()->sole(), CompanyFile::query()->where('collection', 'project_document')->sole()]);
    expect([$doc->added_by, $doc->added_as_company_id, $copy->company_id, $copy->uploaded_by])->toBe([$bea->id, $beta->id, $acme->id, $bea->id])
        // Processed again by the worker in the owner company (the queue runs at once in tests).
        ->and([$copy->status->value, $copy->meta['pages'] ?? null])->toBe(['ready', 1])
        ->and(inCompany($beta, fn () => CompanyFile::query()->findOrFail($id)->collection))->toBe('sicala_attachment')
        ->and(inCompany($acme, fn () => CompanyFile::query()->where('collection', 'sicala_attachment')->count()))->toBe(0);
});

test('sicala:prune removes a chat file never filed after 30 days; a filed one stays', function () {
    sicalaReady();
    $acme = makeCompany();
    $ana = memberOf($acme, 'member');
    $project = makeProject($acme, ['people' => [$ana]]);
    $h = actingInCompany($ana, $acme);
    $conversation = sicalaConversation($h, '/api/v1/company/sicala');
    $kept = chatUpload($h, $conversation, pdfWithPages([pageText(1)]), name: 'kept.pdf');
    $gone = chatUpload($h, $conversation, pdfWithPages([pageText(2)]), name: 'gone.pdf');
    placeFile($ana, $acme, $conversation, ['fileId' => $kept, 'projectId' => $project->id, 'collection' => 'general']);

    Carbon::setTestNow(now()->addDays(29));
    Artisan::call('sicala:prune');
    expect(inCompany($acme, fn () => ConversationFile::query()->count()))->toBe(2);

    Carbon::setTestNow(now()->addDays(2));
    Artisan::call('sicala:prune');
    expect(Artisan::output())->toContain('1 chat file(s)')
        ->and(inCompany($acme, fn () => ConversationFile::query()->pluck('file_id')->all()))->toBe([$kept])
        ->and(inCompany($acme, fn () => CompanyFile::withTrashed()->findOrFail($gone)->trashed()))->toBeTrue();
});

test('the database refuses a chat-file link that points into another company', function () {
    $acme = makeCompany();
    $beta = makeCompany();
    $ana = memberOf($acme, 'member');
    sicalaReady();
    $conversation = sicalaConversation(actingInCompany($ana, $acme), '/api/v1/company/sicala');
    $betaFile = (string) Str::uuid7();
    inCompany($beta, fn () => DB::table('company_files')->insert(['id' => $betaFile, 'company_id' => $beta->id, 'collection' => 'sicala_attachment', 'status' => 'ready', 'declared_type' => 'application/pdf', 'declared_bytes' => 10, 's3_key' => 'company-files/'.$beta->id.'/'.$betaFile, 'meta' => '{}', 'created_at' => now(), 'updated_at' => now()]));

    expect(sqlState('insert into sicala_conversation_files (id, company_id, conversation_id, file_id, created_at) values (?, ?, ?, ?, now())', [(string) Str::uuid7(), $acme->id, $conversation, $betaFile]))->toBe('23503');
});

/**
 * The filesToFile of the last session context the model received in this request (P2-06 walk 1, F1).
 *
 * @return list<array<string, mixed>>|null
 */
function contextChatFiles(ProviderRequest $request): ?array
{
    $last = null;
    $messages = $request->messages;
    array_walk_recursive($messages, function (mixed $value) use (&$last): void {
        if (is_string($value) && str_starts_with($value, 'Session context from the Prodmee server')) {
            $last = $value;
        }
    });
    $decoded = is_string($last) ? json_decode(substr($last, (int) strpos($last, "\n") + 1), true) : null;
    $files = is_array($decoded) ? ($decoded['filesToFile'] ?? null) : null;

    /** @var list<array<string, mixed>>|null $files */
    return is_array($files) ? $files : null;
}

test('F1: a file attached with the request in the same message: the context gives its id, and place_file with that id makes the card', function () {
    $acme = makeCompany();
    $ana = memberOf($acme, 'member', ['locale' => 'en']);
    $project = makeProject($acme, ['title' => 'Faro', 'people' => [$ana]]);
    $h = actingInCompany($ana, $acme);
    $conversation = sicalaConversation($h, '/api/v1/company/sicala');
    $id = chatUpload($h, $conversation, pdfWithPages([pageText(1)]), name: 'treatment.pdf');
    $fake = sicalaReady()->queue(
        ['blocks' => [['tool' => 'place_file', 'input' => ['fileId' => $id, 'projectId' => $project->id, 'collection' => 'scripts', 'label' => 'Treatment']]]],
    );

    app('auth')->forgetGuards();
    $stream = postJson("/api/v1/company/sicala/conversations/{$conversation}/messages", ['text' => 'File this into the project\'s Scripts as Treatment', 'fileIds' => [$id]], $h)->assertOk();

    $proposal = sseEvent($stream, 'tool.proposal');
    expect(contextChatFiles($fake->requests[0]))->toBe([['id' => $id, 'name' => 'treatment.pdf']])
        ->and($proposal['summary'] ?? null)->toBe(['project' => 'Faro', 'file' => 'treatment.pdf', 'collection' => 'Scripts', 'label' => 'Treatment']);
});

test('F1: a file attached two messages earlier is still listed (name and id, never its content) and can be filed; once filed it is no longer listed', function () {
    $acme = makeCompany();
    $ana = memberOf($acme, 'member', ['locale' => 'en']);
    $project = makeProject($acme, ['title' => 'Faro', 'people' => [$ana]]);
    $h = actingInCompany($ana, $acme);
    $conversation = sicalaConversation($h, '/api/v1/company/sicala');
    $id = chatUpload($h, $conversation, pdfWithPages([pageText(1)]), name: 'treatment.pdf');
    $fake = sicalaReady()->queue(
        ['blocks' => [['text' => 'It is a treatment.']]],
        ['blocks' => [['text' => 'Noted.']]],
        ['blocks' => [['tool' => 'place_file', 'input' => ['fileId' => $id, 'projectId' => $project->id, 'collection' => 'scripts']]]],
    );
    $say = function (string $text, array $fileIds = []) use ($conversation, $h) {
        app('auth')->forgetGuards();

        return postJson("/api/v1/company/sicala/conversations/{$conversation}/messages", ['text' => $text, 'fileIds' => $fileIds], $h)->assertOk();
    };
    $say('What is this?', [$id])->streamedContent();
    $say('Thanks')->streamedContent();
    $third = $say('Now file it into the project\'s Scripts');

    $context = (string) json_encode(contextChatFiles($fake->requests[2]));
    expect(contextChatFiles($fake->requests[2]))->toBe([['id' => $id, 'name' => 'treatment.pdf']])
        ->and($context)->not->toContain('The keeper')
        ->and(sseEvent($third, 'tool.proposal')['tool'] ?? null)->toBe('place_file');

    $runId = proposalRunId($third);
    app('auth')->forgetGuards();
    $fake->queue(['blocks' => [['text' => 'Filed.']]], ['blocks' => [['text' => 'Ok.']]]);
    postJson("/api/v1/company/sicala/tool-runs/{$runId}/confirm", [], $h)->assertOk()->streamedContent();
    $say('Anything else?')->streamedContent();
    $last = Arr::last($fake->requests);
    expect($last)->toBeInstanceOf(ProviderRequest::class)
        ->and($last instanceof ProviderRequest ? contextChatFiles($last) : null)->toBe([]);
});

test('F1: a made-up file id (the file\'s name, as the real model sent, or another uuid) is refused before a card', function () {
    $acme = makeCompany();
    $ana = memberOf($acme, 'member', ['locale' => 'en']);
    $project = makeProject($acme, ['title' => 'Faro', 'people' => [$ana]]);
    $h = actingInCompany($ana, $acme);
    $conversation = sicalaConversation($h, '/api/v1/company/sicala');
    $id = chatUpload($h, $conversation, pdfWithPages([pageText(1)]), name: 'treatment.pdf');
    sicalaReady()->queue(
        ['blocks' => [['tool' => 'place_file', 'input' => ['fileId' => 'treatment.pdf', 'projectId' => $project->id, 'collection' => 'scripts']]]],
        ['blocks' => [['tool' => 'place_file', 'input' => ['fileId' => (string) Str::uuid7(), 'projectId' => $project->id, 'collection' => 'scripts']]]],
        ['blocks' => [['text' => 'I could not file it.']]],
    );

    app('auth')->forgetGuards();
    $stream = postJson("/api/v1/company/sicala/conversations/{$conversation}/messages", ['text' => 'File it', 'fileIds' => [$id]], $h)->assertOk();

    expect(array_column(sseEvents($stream), 'event'))->not->toContain('tool.proposal')
        ->and(inCompany($acme, fn () => CompanyToolRun::query()->pluck('error_code')->all()))->toBe(['invalid_input:fileId', 'file_not_found'])
        ->and(inCompany($acme, fn () => ProjectDocument::query()->count()))->toBe(0);
});

test('L3 (live-ai run 2): the prompt says filesToFile is what can still be filed, never what can be read', function () {
    expect(SystemPrompt::TEXT)
        ->toContain('Every document attached to a message, a project document or a file dropped into this chat, is read from that message itself.')
        ->toContain("The session context's filesToFile lists the files dropped into this chat that can still be filed into a project (name and id); it says nothing about what you can read.")
        ->and(str_contains(SystemPrompt::TEXT, 'chatFiles'))->toBeFalse();
});

test('L3: a message with a project document and no chat file: the document is sent with the message, and filesToFile is empty', function () {
    $fake = sicalaReady()->queue(['blocks' => [['text' => 'It is a script.']]]);
    $acme = makeCompany();
    $ana = memberOf($acme, 'owner');
    $project = makeProject($acme, ['title' => 'Faro', 'format' => 'film', 'people' => [$ana]]);
    $h = actingInCompany($ana, $acme);
    uploadTo($project, $h, 'scripts', pdfWithPages([pageText(1)]), 'application/pdf', 'script.pdf', 'script.pdf')->assertStatus(202);
    $doc = inCompany($acme, fn () => ProjectDocument::query()->sole()->id);
    $conversation = sicalaConversation($h, '/api/v1/company/sicala');

    app('auth')->forgetGuards();
    postJson("/api/v1/company/sicala/conversations/{$conversation}/messages", ['text' => 'What happens in it?', 'projectId' => $project->id, 'documentIds' => [$doc]], $h)->assertOk()->streamedContent();

    $sent = (string) json_encode($fake->requests[0]->messages, JSON_UNESCAPED_UNICODE);
    expect($sent)->toContain('Attached document: script.pdf')->toContain('Page 1 The keeper')
        ->and(contextChatFiles($fake->requests[0]))->toBe([]);
});
