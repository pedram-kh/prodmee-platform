<?php

/*
| Tenancy test helpers (07-TESTING "actingInCompany", P1-02 T12). Company-owned rows are created
| inside their company, through the same creating hook as production code.
*/

use App\Domain\Greenlight\Models\CommitteeMember;
use App\Domain\Identity\Models\PersonalAccessToken;
use App\Domain\Identity\Models\SecondFactor;
use App\Domain\Identity\Models\User;
use App\Domain\Identity\Services\Totp;
use App\Domain\Platform\Models\Notification;
use App\Domain\Platform\Services\Flags;
use App\Domain\Platform\Storage\ObjectStore;
use App\Domain\Sicala\Models\Message;
use App\Domain\Sicala\Provider\FakeProvider;
use App\Domain\Sicala\Services\ToolContext;
use App\Domain\Slate\Models\Event;
use App\Domain\Slate\Models\EventInvitee;
use App\Domain\Slate\Models\PartnerProjectMember;
use App\Domain\Slate\Models\Project;
use App\Domain\Slate\Models\ProjectCompany;
use App\Domain\Slate\Models\ProjectGroup;
use App\Domain\Slate\Models\ProjectMember;
use App\Domain\Slate\Models\Task;
use App\Domain\Slate\Models\TaskAssignee;
use App\Domain\Tenancy\Mail\InvitationMail;
use App\Domain\Tenancy\Models\Company;
use App\Domain\Tenancy\Models\CompanySettings;
use App\Domain\Tenancy\Models\Group;
use App\Domain\Tenancy\Models\GroupMember;
use App\Domain\Tenancy\Models\Membership;
use App\Support\Tenancy\CurrentCompany;
use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;

use function Pest\Laravel\get;
use function Pest\Laravel\getJson;
use function Pest\Laravel\postJson;

/**
 * @template T
 *
 * @param  Closure(): T  $callback
 * @return T
 */
function inCompany(Company|string $company, Closure $callback): mixed
{
    return app(CurrentCompany::class)->runAs($company instanceof Company ? $company->id : $company, $callback);
}

/** @param  array<string, mixed>  $attributes */
function makeCompany(array $attributes = []): Company
{
    $company = Company::factory()->create($attributes);
    inCompany($company, fn () => CompanySettings::query()->create([]));

    return $company;
}

function addMember(Company $company, User $user, string $role = 'member', string $status = 'active'): Membership
{
    return inCompany($company, fn () => Membership::query()->create([
        'user_id' => $user->id,
        'role' => $role,
        'status' => $status,
    ]));
}

/**
 * A new active user who is a member of the company with the given role.
 *
 * @param  array<string, mixed>  $userAttributes
 */
function memberOf(Company $company, string $role = 'member', array $userAttributes = [], string $status = 'active'): User
{
    $user = User::factory()->create($userAttributes);
    addMember($company, $user, $role, $status);

    return $user;
}

/**
 * Bearer headers for this user. Also forgets the resolved auth guards: within one test the guard
 * would otherwise keep the user of the first request for every later request.
 *
 * @return array<string, string>
 */
function signedInHeaders(User $user): array
{
    app('auth')->forgetGuards();

    return ['Authorization' => 'Bearer '.$user->createToken('web', ['*'], now()->addDays(30))->plainTextToken];
}

/**
 * Headers for a request as this user, in this company (07-TESTING actingInCompany).
 *
 * @return array<string, string>
 */
function actingInCompany(User $user, Company|string $company): array
{
    return signedInHeaders($user) + ['X-Company' => $company instanceof Company ? $company->id : $company];
}

/** The token from the link in the last invitation email sent (Mail::fake()). */
function lastInvitationToken(): string
{
    $mail = Mail::sent(InvitationMail::class)->last();
    assert($mail instanceof InvitationMail);
    parse_str((string) parse_url($mail->url, PHP_URL_QUERY), $query);
    $token = $query['token'] ?? null;
    assert(is_string($token));

    return $token;
}

/* Reading a user's membership in a company (inside that company). */

function membershipOf(Company $company, User $user): Membership
{
    return inCompany($company, fn () => Membership::query()->where('user_id', $user->id)->firstOrFail());
}

function roleOf(Company $company, User $user): string
{
    return membershipOf($company, $user)->role->value;
}

function statusOf(Company $company, User $user): string
{
    return membershipOf($company, $user)->status->value;
}

/* Files (P1-04). */

/** A generated fixture image (tests/Fixtures/images/generate.php). */
function fixtureImage(string $name): string
{
    $bytes = file_get_contents(__DIR__.'/Fixtures/images/'.$name);
    assert(is_string($bytes));

    return $bytes;
}

/**
 * Posts a signed upload form to storage as a browser does: the form fields first, the file last.
 *
 * @param  array<string, string>  $fields
 */
function postUploadForm(string $url, array $fields, string $bytes, string $type = 'application/octet-stream'): int
{
    $data = $fields;
    $data['file'] = new CURLStringFile($bytes, 'upload', $type);
    $curl = curl_init($url);
    curl_setopt_array($curl, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => $data, CURLOPT_RETURNTRANSFER => true]);
    curl_exec($curl);

    return (int) curl_getinfo($curl, CURLINFO_HTTP_CODE);
}

/** Deletes every object under these prefixes in the test bucket. */
function clearStoragePrefixes(string ...$prefixes): void
{
    $store = app(ObjectStore::class);
    foreach ($prefixes as $prefix) {
        $listed = $store->client()->listObjectsV2(['Bucket' => $store->bucket(), 'Prefix' => $prefix]);
        $contents = $listed['Contents'] ?? [];
        foreach (is_array($contents) ? $contents : [] as $object) {
            if (is_array($object) && is_string($object['Key'] ?? null)) {
                $store->delete($object['Key']);
            }
        }
    }
}

/** @return array<string, string> path relative to api/ => source */
function appSources(): array
{
    $root = dirname(__DIR__);
    $sources = [];
    $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root.'/app', FilesystemIterator::SKIP_DOTS));
    foreach ($iterator as $file) {
        if ($file instanceof SplFileInfo && $file->getExtension() === 'php') {
            $sources[str_replace($root.'/', '', $file->getPathname())] = (string) file_get_contents($file->getPathname());
        }
    }
    ksort($sources);

    return $sources;
}

/**
 * Run as a member of a company, as SetCurrentCompany would for a request (P1-06: Sícala's tools
 * check the same policies as the routes, which read the member's role).
 *
 * @template T
 *
 * @param  Closure(): T  $callback
 * @return T
 */
function asMemberOf(Company $company, User $user, Closure $callback): mixed
{
    $membership = membershipOf($company, $user);
    $current = app(CurrentCompany::class);
    $current->enterAsMember($company->id, $membership->id, $membership->role->value, $user->id);
    try {
        return $callback();
    } finally {
        $current->clear();
    }
}

/** A Sícala tool context for a person, in a company (with their role) or personal. */
function toolContext(User $user, ?Company $company = null): ToolContext
{
    $role = $company === null ? null : membershipOf($company, $user)->role->value;

    return new ToolContext($user, $user->id, $company?->id, $role);
}

/**
 * P1-06: Sícala ready to answer in a test: prices loaded, a platform key set (never a real one),
 * and the scripted model returned so the test can queue replies and read what was sent.
 */
function sicalaReady(): FakeProvider
{
    Artisan::call('sicala:prices');
    config(['services.anthropic.key' => 'sk-ant-test-platform-key-0000']);

    // In tests the model provider is this scripted fake (SicalaServiceProvider).
    return app(FakeProvider::class);
}

/**
 * The events of a Sícala stream, in order (comments such as `: ping` are skipped).
 *
 *
 * @param  TestResponse<Response>  $response
 * @return list<array{event: string, data: array<string, mixed>}>
 */
function sseEvents(TestResponse $response): array
{
    $events = [];
    foreach (preg_split('/\n\n/', $response->streamedContent()) ?: [] as $chunk) {
        $event = null;
        $data = [];
        foreach (explode("\n", trim($chunk)) as $line) {
            if (str_starts_with($line, 'event: ')) {
                $event = substr($line, 7);
            } elseif (str_starts_with($line, 'data: ')) {
                $decoded = json_decode(substr($line, 6), true);
                $data = is_array($decoded) ? $decoded : [];
            }
        }
        if ($event !== null) {
            /** @var array<string, mixed> $data */
            $events[] = ['event' => $event, 'data' => $data];
        }
    }

    return $events;
}

/**
 * The event names of a Sícala stream.
 *
 * @param  TestResponse<Response>  $response
 * @return list<string>
 */
function sseNames(TestResponse $response): array
{
    return array_map(fn (array $e) => $e['event'], sseEvents($response));
}

/**
 * A new Sícala conversation through the API; returns its id.
 *
 * @param  array<string, string>  $headers
 */
function sicalaConversation(array $headers, string $base = '/api/v1/me/sicala'): string
{
    $id = Pest\Laravel\postJson($base.'/conversations', [], $headers)->assertCreated()->json('data.id');
    assert(is_string($id));

    return $id;
}

/** The run id of the proposal on a Sícala stream. *
 * @param  TestResponse<Response>  $stream
 */
function proposalRunId(TestResponse $stream): string
{
    foreach (sseEvents($stream) as $event) {
        if ($event['event'] === 'tool.proposal' && is_string($event['data']['runId'] ?? null)) {
            return $event['data']['runId'];
        }
    }
    throw new RuntimeException('no tool.proposal on the stream');
}

/**
 * The data of the first event with this name.
 *
 * @param  TestResponse<Response>  $stream
 * @return array<string, mixed>
 */
function sseEvent(TestResponse $stream, string $name): array
{
    foreach (sseEvents($stream) as $event) {
        if ($event['event'] === $name) {
            return $event['data'];
        }
    }

    return [];
}

/**
 * The roles of a conversation's stored messages, in order.
 *
 * @return list<string>
 */
function messageRoles(string $modelClass, string $conversationId): array
{
    /** @var class-string<Message> $modelClass */
    return array_values(array_map(
        fn (Message $m): string => $m->role->value,
        $modelClass::query()->where('conversation_id', $conversationId)->orderBy('created_at')->orderBy('id')->get()->all(),
    ));
}

/** A value as text: strings as they are, anything else as JSON (for asserting on mixed data). */
function textOf(mixed $value): string
{
    return is_string($value) ? $value : (string) json_encode($value, JSON_UNESCAPED_UNICODE);
}

/**
 * A platform admin with an enrolled second factor (P1-07). Returns the user and the secret, so a
 * test can make codes.
 *
 * @param  array<string, mixed>  $attributes
 * @return array{0: User, 1: string}
 */
function enrolledAdmin(array $attributes = []): array
{
    $admin = User::factory()->platformAdmin()->create($attributes);
    $secret = Totp::newSecret();
    SecondFactor::query()->create([
        'user_id' => $admin->id,
        'secret_encrypted' => $secret,
        'confirmed_at' => now(),
    ]);

    return [$admin, $secret];
}

/**
 * Bearer headers for a platform admin whose token passed the second factor $minutesAgo minutes ago
 * (null: never). Returns the headers and the token id.
 *
 * @return array{0: array<string, string>, 1: string}
 */
function adminHeaders(User $admin, ?int $minutesAgo = 0): array
{
    app('auth')->forgetGuards();
    $token = $admin->createToken('web', ['*'], now()->addDays(30));
    if ($minutesAgo !== null) {
        PersonalAccessToken::query()->whereKey($token->accessToken->getKey())->update(['second_factor_at' => now()->subMinutes($minutesAgo)]);
    }

    $id = $token->accessToken->getKey();

    return [['Authorization' => 'Bearer '.$token->plainTextToken], is_string($id) ? $id : ''];
}

/** The current code of a TOTP secret, or one from another step. */
function totpNow(string $secret, int $stepOffset = 0): string
{
    return Totp::codeAt($secret, Totp::step(now()->getTimestamp()) + $stepOffset);
}

/**
 * Runs an artisan command now and returns its exit code (PendingCommand runs only when destroyed).
 *
 * @param  array<string, mixed>  $options
 */
function runArtisan(string $command, array $options = []): int
{
    return Artisan::call($command, $options);
}

/**
 * A string at a JSON path of a response ('' when it is not a string).
 *
 * @param  TestResponse<Response>  $response
 */
function jsonString(TestResponse $response, string $path): string
{
    $value = $response->json($path);

    return is_string($value) ? $value : '';
}

/**
 * The strings in a JSON list at a path.
 *
 * @param  TestResponse<Response>  $response
 * @return list<string>
 */
function jsonStrings(TestResponse $response, string $path): array
{
    $value = $response->json($path);

    return is_array($value) ? array_values(array_filter($value, 'is_string')) : [];
}

/**
 * Runs one statement in a savepoint and returns its SQLSTATE, or 'ok' (P1-05; shared since P2-01).
 *
 * @param  list<mixed>  $bindings
 */
function sqlState(string $sql, array $bindings = []): string
{
    try {
        DB::transaction(fn () => DB::statement($sql, $bindings));

        return 'ok';
    } catch (QueryException $e) {
        return (string) $e->getCode();
    }
}

/**
 * A project in a company (P2-01), written as the action would: stage idea, stage_changed_at now.
 * `people` (P2-02): accounts put on the project (members and externals see only projects they are on).
 *
 * @param  array<string, mixed>  $attributes
 */
function makeProject(Company $company, array $attributes = []): Project
{
    return inCompany($company, function () use ($attributes) {
        $project = new Project(array_intersect_key($attributes + ['title' => 'A project', 'format' => 'series'], array_flip(Project::EDITABLE)));
        $project->stage = is_string($attributes['stage'] ?? null) ? $attributes['stage'] : 'idea';
        $project->stage_changed_at = now();
        $project->created_by = is_string($attributes['created_by'] ?? null) ? $attributes['created_by'] : null;
        $project->save();
        foreach (is_array($attributes['people'] ?? null) ? $attributes['people'] : [] as $person) {
            assert($person instanceof User);
            ProjectMember::query()->create(['project_id' => $project->id, 'user_id' => $person->id]);
        }

        return $project;
    });
}

/** Put people on a project (P2-02), as the people endpoint would, without the activity row. */
function onProject(Project $project, User ...$people): void
{
    inCompany($project->company_id, function () use ($project, $people) {
        foreach ($people as $person) {
            ProjectMember::query()->create(['project_id' => $project->id, 'user_id' => $person->id]);
        }
    });
}

/**
 * A partnership on a project (P2-02 half 2), written as the accept action would leave it: the owner
 * company owns the row. `people`: the partner's own people on it (partner_project_members).
 *
 * @param  list<User>  $people
 */
function makePartnership(Project $project, Company $partner, string $access = 'read', string $status = 'active', array $people = []): ProjectCompany
{
    $row = inCompany($project->company_id, fn () => ProjectCompany::query()->create([
        'project_id' => $project->id, 'partner_company_id' => $partner->id, 'access' => $access, 'status' => $status,
    ]));
    inCompany($partner, function () use ($row, $people) {
        foreach ($people as $person) {
            PartnerProjectMember::query()->create(['partnership_id' => $row->id, 'user_id' => $person->id]);
        }
    });

    return $row;
}

/**
 * P2-06: upload $bytes into a company Sícala conversation through the routes; the file's id.
 *
 * @param  array<string, string>  $h
 */
function chatUpload(array $h, string $conversation, string $bytes, string $type = 'application/pdf', string $name = 'notes.pdf'): string
{
    app('auth')->forgetGuards();
    $ticket = Pest\Laravel\postJson("/api/v1/company/sicala/conversations/{$conversation}/files", ['contentType' => $type, 'sizeBytes' => strlen($bytes), 'name' => $name], $h)->assertCreated();
    /** @var array<string, string> $fields */
    $fields = $ticket->json('data.fields');
    expect(postUploadForm(jsonString($ticket, 'data.url'), $fields, $bytes, $type))->toBe(204);
    app('auth')->forgetGuards();
    $id = jsonString($ticket, 'data.id');
    Pest\Laravel\postJson("/api/v1/company/sicala/conversations/{$conversation}/files/{$id}/confirm", [], $h)->assertStatus(202);

    return $id;
}

/**
 * Seat people on a company's greenlight committee (P3), as the committee route would, without the
 * activity row or the notification.
 */
function seat(Company $company, User ...$people): void
{
    inCompany($company, function () use ($people) {
        foreach ($people as $person) {
            CommitteeMember::query()->create(['user_id' => $person->id]);
        }
    });
}

/** CH-007 F7: a company that sees Sícala's money amounts (the flag a platform admin sets). */
function showSicalaCosts(Company $company): void
{
    app(Flags::class)->set('sicala.show_costs', true, $company->id);
}

/**
 * CH-008: a group of the company with these people in it, written as ManageGroups would leave it
 * (without the activity rows).
 */
function makeGroup(Company $company, string $name = 'Mexico', User ...$people): Group
{
    return inCompany($company, function () use ($name, $people): Group {
        $group = Group::query()->create(['name' => $name]);
        foreach ($people as $person) {
            GroupMember::query()->create(['group_id' => $group->id, 'user_id' => $person->id]);
        }

        return $group;
    });
}

/** CH-008: a group on a project, as ManageProjectGroups would leave it. */
function groupOnProject(Project $project, Group $group): void
{
    inCompany($project->company_id, fn () => ProjectGroup::query()->create(['project_id' => $project->id, 'group_id' => $group->id]));
}

/**
 * CH-010: a task of the company, written as ManageTasks would leave it (without the activity row
 * or the notice). `project`, `assignee`, `creator`: models.
 *
 * @param  array<string, mixed>  $attributes
 */
function makeTask(Company $company, array $attributes = []): Task
{
    return inCompany($company, function () use ($attributes): Task {
        $project = $attributes['project'] ?? null;
        $assignee = $attributes['assignee'] ?? null;
        $creator = $attributes['creator'] ?? null;
        $task = new Task(array_intersect_key($attributes, array_flip(['title', 'description', 'due_on', 'priority', 'status'])) + ['title' => 'A task']);
        $task->project_id = $project instanceof Project ? $project->id : null;
        $task->created_by = $creator instanceof User ? $creator->id : null;
        if (($attributes['status'] ?? null) === 'done') {
            $task->completed_at = now();
        }
        $task->save();
        // CH-011 X3: the task's people (`assignee` for one, `assignees` for several).
        $people = $attributes['assignees'] ?? ($assignee instanceof User ? [$assignee] : []);
        foreach (is_array($people) ? $people : [] as $person) {
            if ($person instanceof User) {
                TaskAssignee::query()->create(['task_id' => $task->id, 'user_id' => $person->id]);
            }
        }

        return $task;
    });
}

/**
 * CH-010: the titles of the tasks this person sees, A–Z.
 *
 * @return list<string>
 */
function taskTitles(User $user, Company $company, string $query = ''): array
{
    app('auth')->forgetGuards();
    $titles = [];
    $rows = getJson('/api/v1/tasks'.$query, actingInCompany($user, $company))->assertOk()->json('data');
    foreach (is_array($rows) ? $rows : [] as $row) {
        if (is_array($row) && is_string($row['title'] ?? null)) {
            $titles[] = $row['title'];
        }
    }
    sort($titles);

    return $titles;
}

/**
 * CH-010 part B: an event in this company. All-day on `starts_on` (default 2027-03-10) unless
 * `starts_at` is given (then timed, an hour by default). `invitees`: users.
 *
 * @param  array{title?: string, type?: string, project?: Project, creator?: User, starts_on?: string, ends_on?: string, starts_at?: string, ends_at?: string, invitees?: list<User>}  $attributes
 */
function makeEvent(Company $company, array $attributes = []): Event
{
    return inCompany($company, function () use ($attributes): Event {
        $project = $attributes['project'] ?? null;
        $creator = $attributes['creator'] ?? null;
        $event = new Event(['title' => $attributes['title'] ?? 'An event', 'type' => $attributes['type'] ?? 'other']);
        $event->project_id = $project instanceof Project ? $project->id : null;
        $event->created_by = $creator instanceof User ? $creator->id : null;
        if (isset($attributes['starts_at'])) {
            $event->all_day = false;
            $event->starts_at = Carbon::parse($attributes['starts_at'])->utc();
            $event->ends_at = isset($attributes['ends_at']) ? Carbon::parse($attributes['ends_at'])->utc() : $event->starts_at->copy()->addHour();
        } else {
            $event->all_day = true;
            $event->starts_on = Carbon::parse($attributes['starts_on'] ?? '2027-03-10');
            $event->ends_on = isset($attributes['ends_on']) ? Carbon::parse($attributes['ends_on']) : null;
        }
        $event->save();
        foreach ($attributes['invitees'] ?? [] as $user) {
            EventInvitee::query()->create(['event_id' => $event->id, 'user_id' => $user->id, 'invited_by' => $event->created_by]);
        }

        return $event;
    });
}

/**
 * CH-010 part B: the titles of the events this person sees in a range (their days), A–Z.
 *
 * @return list<string>
 */
function eventTitles(User $user, Company $company, string $from = '2027-03-01', string $to = '2027-03-31', string $query = ''): array
{
    app('auth')->forgetGuards();
    $titles = [];
    $rows = getJson("/api/v1/events?from={$from}&to={$to}".$query, actingInCompany($user, $company))->assertOk()->json('data');
    foreach (is_array($rows) ? $rows : [] as $row) {
        if (is_array($row) && is_string($row['title'] ?? null)) {
            $titles[] = $row['title'];
        }
    }
    sort($titles);

    return $titles;
}

/**
 * CH-010: the notification types one person has, oldest first.
 *
 * @return list<string>
 */
function noticesOf(string $userId): array
{
    /** @var list<string> */
    return Notification::query()->where('user_id', $userId)->orderBy('created_at')->pluck('type')->all();
}

/** CH-010 part C: a subscribe link for this person; its token. */
function feedFor(User $user, Company $company, bool $tasks = false): string
{
    app('auth')->forgetGuards();
    $url = jsonString(postJson('/api/v1/me/calendar-feed', ['includeTasks' => $tasks], actingInCompany($user, $company))->assertCreated(), 'data.url');
    $base = config('app.web_url');
    expect($url)->toStartWith((is_string($base) ? rtrim($base, '/') : '').'/api/v1/public/calendar/cal_')->toEndWith('.ics');

    return (string) preg_replace('/^.*\/calendar\/(cal_[A-Za-z0-9_-]+)\.ics$/', '$1', $url);
}

/** @return TestResponse<Response> */
function fetchFeed(string $token): TestResponse
{
    app('auth')->forgetGuards();

    return get("/api/v1/public/calendar/{$token}.ics");
}

/**
 * The unavailable answer, as one comparable string (status, body, the headers that matter).
 *
 * @param  TestResponse<Response>  $r
 */
function answerOf(TestResponse $r): string
{
    $headers = [];
    foreach (['content-type', 'cache-control', 'x-robots-tag', 'referrer-policy'] as $h) {
        $headers[] = $h.'='.$r->headers->get($h);
    }

    return $r->status().'|'.$r->getContent().'|'.implode(';', $headers);
}

/** CH-010 part C: the feed's body for this token (an empty string when there is none). */
function feedText(string $token): string
{
    $body = fetchFeed($token)->getContent();

    return is_string($body) ? $body : '';
}
