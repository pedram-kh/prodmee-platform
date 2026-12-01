<?php

use App\Domain\Identity\Jobs\SendLoginCode;
use App\Domain\Identity\Models\LoginCode;
use App\Domain\Identity\Models\PersonalAccessToken;
use App\Domain\Identity\Models\User;
use App\Domain\Platform\Jobs\CheckImageWorker;
use App\Domain\Platform\Jobs\ProcessUserFile;
use App\Domain\Tenancy\Jobs\SendInvitation;
use Illuminate\Console\Scheduling\Event as ScheduledEvent;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Redis;
use Illuminate\Testing\PendingCommand;

use function Pest\Laravel\artisan;
use function Pest\Laravel\get;

/*
| Horizon queues, the schedule and the prune commands (P1-05 S5, D8, D9; C5 in smoke-image.sh).
*/

/** @param  array<string, mixed>  $options */
function schedulerArtisan(string $command, array $options = []): PendingCommand
{
    $pending = artisan($command, $options);
    assert($pending instanceof PendingCommand);

    return $pending;
}

test('the schedule runs the prune commands daily and the heartbeat every minute, all on one server without overlap', function () {
    $events = collect(app(Schedule::class)->events())->mapWithKeys(fn (ScheduledEvent $e) => [
        trim(str_replace(["'".PHP_BINARY."'", "'artisan'", PHP_BINARY, 'artisan'], '', (string) $e->command)) => [$e->expression, $e->onOneServer, $e->withoutOverlapping],
    ])->all();

    expect($events)->toBe([
        'scheduler:heartbeat' => ['* * * * *', true, true],
        'files:prune --limit=5000' => ['10 3 * * *', true, true],
        'auth:prune' => ['20 3 * * *', true, true],
        'notifications:prune' => ['30 3 * * *', true, true],
        'jobs:prune-failed' => ['40 3 * * *', true, true],
        'sicala:prune --limit=500' => ['50 3 * * *', true, true],
        // CH-010 K5: "due tomorrow", hourly, in each assignee's time zone.
        'tasks:due-tomorrow' => ['0 * * * *', true, true],
    ]);
});

test('auth:prune removes only expired codes and tokens past retention; --dry-run changes nothing', function () {
    $user = User::factory()->create();
    $code = fn (string $expires) => LoginCode::query()->forceCreate(['email' => $user->email, 'code_hash' => str_repeat('a', 64), 'attempts' => 0, 'expires_at' => now()->add($expires)])->id;
    $token = function (?string $expires) use ($user): string {
        $new = $user->createToken('web', ['*'], $expires === null ? null : now()->add($expires));
        $id = $new->accessToken->getKey();
        assert(is_string($id));

        return $id;
    };
    $keepCodes = [$code('5 minutes'), $code('-23 hours')];
    $goneCodes = [$code('-25 hours')];
    $keepTokens = [$token('30 days'), $token('-6 days'), $token(null)];
    $goneTokens = [$token('-8 days')];

    schedulerArtisan('auth:prune', ['--dry-run' => true])->expectsOutputToContain('would_delete: login_codes=1 tokens=1')->assertSuccessful();
    expect(LoginCode::query()->count())->toBe(3)->and(PersonalAccessToken::query()->count())->toBe(4);

    schedulerArtisan('auth:prune')->expectsOutputToContain('deleted: login_codes=1 tokens=1')->assertSuccessful();
    expect(LoginCode::query()->pluck('id')->all())->toEqualCanonicalizing($keepCodes)
        ->and(PersonalAccessToken::query()->pluck('id')->all())->toEqualCanonicalizing($keepTokens)
        ->and(LoginCode::query()->whereIn('id', $goneCodes)->exists())->toBeFalse()
        ->and(PersonalAccessToken::query()->whereIn('id', $goneTokens)->exists())->toBeFalse();
});

test('a job that fails all its tries is kept in failed_jobs, and jobs:prune-failed removes it after 7 days', function () {
    DB::table('failed_jobs')->insert([
        ['uuid' => 'old', 'connection' => 'redis', 'queue' => 'default', 'payload' => '{}', 'exception' => 'x', 'failed_at' => now()->subDays(8)],
        ['uuid' => 'new', 'connection' => 'redis', 'queue' => 'default', 'payload' => '{}', 'exception' => 'x', 'failed_at' => now()->subDays(6)],
    ]);
    schedulerArtisan('jobs:prune-failed', ['--dry-run' => true])->expectsOutputToContain('would_delete=1')->assertSuccessful();
    expect(DB::table('failed_jobs')->count())->toBe(2);
    schedulerArtisan('jobs:prune-failed')->expectsOutputToContain('deleted=1')->assertSuccessful();
    expect(DB::table('failed_jobs')->pluck('uuid')->all())->toBe(['new']);

    // The table is the one the queue's failed-job logger writes to (it did not exist before P1-05).
    app('queue.failer')->log('redis', 'default', '{"uuid":"0193aaaa-0000-7000-8000-000000000001","job":"x"}', new RuntimeException('boom'));
    expect(DB::table('failed_jobs')->count())->toBe(2);
});

test('the Horizon dashboard does not exist, even locally', function () {
    app()['env'] = 'local';

    get('/horizon')->assertNotFound();
    get('/horizon/api/stats')->assertNotFound();
});

test('jobs run on their queues: login code critical, invitation default, images images', function () {
    Queue::fake();

    SendLoginCode::dispatch('ana@example.test');
    SendInvitation::dispatch('c', 'i');
    ProcessUserFile::dispatch('f');
    CheckImageWorker::dispatch('healthchecks/x');

    Queue::assertPushedOn('critical', SendLoginCode::class);
    Queue::assertPushedOn('default', SendInvitation::class);
    Queue::assertPushedOn('images', ProcessUserFile::class);
    Queue::assertPushedOn('images', CheckImageWorker::class);
});

test('scheduler:heartbeat counts one run per minute and --show reports them', function () {
    Redis::connection()->del('scheduler:heartbeat:'.now()->format('YmdHi'));
    schedulerArtisan('scheduler:heartbeat')->assertSuccessful();

    schedulerArtisan('scheduler:heartbeat', ['--show' => '1'])->expectsOutputToContain('"'.now()->format('YmdHi').'":1')->assertSuccessful();
});
