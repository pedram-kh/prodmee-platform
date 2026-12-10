<?php

use App\Console\Legacy\LegacyBuckets;
use App\Domain\Platform\Models\CompanyFile;
use App\Domain\Platform\Storage\ObjectStore;
use App\Domain\Slate\Models\Project;
use App\Domain\Tenancy\Models\Company;
use Aws\CommandInterface;
use Aws\Middleware;
use Aws\S3\S3Client;
use GuzzleHttp\Promise\PromiseInterface;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;

/*
| LEGACY-02 A1 and A2: `legacy:files-copy`, and the export and manifest through the handover bucket.
| The "old bucket" and the handover bucket are buckets of the S3 stand-in holding made-up files (a
| test picture, a made-up PDF, Word and Excel files, a few bytes of a video); never real data. Every
| call made against the old bucket is recorded: HEAD and GET only, never a write, delete or tag.
*/

const LEGACY_OLD_BUCKET = 'prodmee-test-legacy';
const LEGACY_HANDOVER_BUCKET = 'prodmee-test-handover';

/**
 * The S3 calls recorded since recordCalls(): [name, bucket, copy source].
 *
 * @return ArrayObject<int, array{0: string, 1: string|null, 2: string|null}>
 */
function recorded(): ArrayObject
{
    /** @var ArrayObject<int, array{0: string, 1: string|null, 2: string|null}>|null $calls */
    static $calls = null;

    return $calls ??= new ArrayObject;
}

/** @return list<array{0: string, 1: string|null, 2: string|null}> */
function calls(?string $name = null): array
{
    return array_values(array_filter(recorded()->getArrayCopy(), fn (array $c) => $name === null || $c[0] === $name));
}

/**
 * The manifest a run wrote.
 *
 * @return array{source_export: string, company_id: string, files: list<array{legacy_key: string, target_key: string}>}
 */
function readManifest(string $path): array
{
    /** @var array{source_export: string, company_id: string, files: list<array{legacy_key: string, target_key: string}>} $manifest */
    $manifest = json_decode((string) file_get_contents($path), true, 16, JSON_THROW_ON_ERROR);

    return $manifest;
}

function legacyClient(): S3Client
{
    return app(LegacyBuckets::class)->old(LEGACY_OLD_BUCKET)->client();
}

function emptyBucket(S3Client $client, string $bucket): void
{
    try {
        $client->createBucket(['Bucket' => $bucket]);
    } catch (Throwable) {
        // It exists already.
    }
    $listed = $client->listObjectsV2(['Bucket' => $bucket]);
    foreach ((array) ($listed['Contents'] ?? []) as $object) {
        if (is_array($object) && is_string($object['Key'] ?? null)) {
            $client->deleteObject(['Bucket' => $bucket, 'Key' => $object['Key']]);
        }
    }
}

/**
 * The made-up old objects, by old key (the export's imported files: cover, PDF, Word, Excel, video).
 *
 * @return array<string, string>
 */
function oldObjects(): array
{
    return [
        'projects/10/cover/b.jpg' => fixtureImage('photo-exif.jpg'),
        'projects/10/script/x.pdf' => pdfBytes(),
        'projects/11/file/y.docx' => docxBytes(),
        'projects/12/budget/w.xlsx' => xlsxBytes(),
        'projects/12/file/v.mov' => mp4Bytes(3000, 'qt  '),
    ];
}

/** @param  array<string, string>|null  $objects */
function putOldObjects(?array $objects = null): void
{
    foreach ($objects ?? oldObjects() as $key => $bytes) {
        legacyClient()->putObject(['Bucket' => LEGACY_OLD_BUCKET, 'Key' => $key, 'Body' => $bytes]);
    }
}

/** Record every later call made by both clients: the old bucket's and the platform's own. */
function recordCalls(): void
{
    recorded()->exchangeArray([]);
    $tap = Middleware::tap(function (CommandInterface $command) {
        $bucket = $command['Bucket'] ?? null;
        $source = $command['CopySource'] ?? null;
        recorded()->append([$command->getName(), is_string($bucket) ? $bucket : null, is_string($source) ? $source : null]);
    });
    legacyClient()->getHandlerList()->appendSign($tap, 'legacy-test-tap');
    app(ObjectStore::class)->client()->getHandlerList()->appendSign($tap, 'legacy-test-tap');
    app(LegacyBuckets::class)->handover(LEGACY_HANDOVER_BUCKET)->client()->getHandlerList()->appendSign($tap, 'legacy-test-tap');
}

/** @return list<string> the names of the calls made against a bucket */
function callsOn(string $bucket): array
{
    return array_values(array_map(fn (array $c) => $c[0], array_filter(calls(), fn (array $c) => $c[1] === $bucket)));
}

/** Import the made-up export with a manifest; the manifest's path. */
function importForCopy(): string
{
    $manifest = sys_get_temp_dir().'/legacy-manifest-'.bin2hex(random_bytes(6)).'.json';
    [$code] = legacyImport(legacyExport(), ['--manifest' => $manifest]);
    expect($code)->toBe(0);

    return $manifest;
}

/**
 * @param  array<string, mixed>  $options
 * @return array{0: int, 1: string}
 */
function filesCopy(string $manifest, array $options = []): array
{
    $code = Artisan::call('legacy:files-copy', ['--manifest' => $manifest, '--old-bucket' => LEGACY_OLD_BUCKET] + $options);

    return [$code, Artisan::output()];
}

/** @return array<int, string> old file id => status */
function importedStatuses(): array
{
    return inCompany(importedCompany(), fn () => collect([101, 102, 103, 105, 106])
        ->mapWithKeys(fn (int $old) => [$old => CompanyFile::query()->findOrFail(legacyNew('project_files', $old))->status->value])->all());
}

/** @return array<int, string> */
function statusesAfterCopy(): array
{
    /** @var array<int, string> $statuses */
    $statuses = importedStatuses();

    return $statuses;
}

beforeEach(function () {
    asLocal();
    Mail::fake();
    Queue::fake();
    Notification::fake();
    emptyBucket(legacyClient(), LEGACY_OLD_BUCKET);
    emptyBucket(legacyClient(), LEGACY_HANDOVER_BUCKET);
});

afterEach(function () {
    clearStoragePrefixes('company-files/', 'incoming/');
    emptyBucket(legacyClient(), LEGACY_OLD_BUCKET);
    emptyBucket(legacyClient(), LEGACY_HANDOVER_BUCKET);
});

test('A1: every imported file is copied, checked and processed; the cover is set; no mail, job or notification', function () {
    $manifest = importForCopy();
    putOldObjects();

    [$code, $out] = filesCopy($manifest);

    expect($code)->toBe(0)->and($out)->toContain('Failed: 0.')
        ->and(importedStatuses())->toBe([101 => 'ready', 102 => 'ready', 103 => 'ready', 105 => 'ready', 106 => 'ready']);
    inCompany(importedCompany(), function () {
        $pdf = CompanyFile::query()->findOrFail(legacyNew('project_files', 102));
        expect($pdf->checksum)->toBe(hash('sha256', oldObjects()['projects/10/script/x.pdf']))
            ->and(app(ObjectStore::class)->head($pdf->originalKey()))->not->toBeNull()
            ->and(app(ObjectStore::class)->head($pdf->incomingKey()))->toBeNull();
        // The cover is set on its project only now that its file is ready (LEGACY-01 BR5).
        expect(Project::query()->findOrFail(legacyNew('projects', 10))->cover_file_id)->toBe(legacyNew('project_files', 101));
        $video = CompanyFile::query()->findOrFail(legacyNew('project_files', 106));
        expect($video->meta)->toEqual(['original' => true, 'video' => true])
            ->and(app(ObjectStore::class)->head($video->originalKey()))->not->toBeNull();
    });
    Mail::assertNothingOutgoing();
    Queue::assertNothingPushed();
    Notification::assertNothingSent();
});

test('A1: the old bucket is only read: HEAD and GET, never a write, delete or tag; the copy is a call on the new bucket', function () {
    $manifest = importForCopy();
    putOldObjects();
    recordCalls();

    expect(filesCopy($manifest)[0])->toBe(0);
    // Again, so the re-run's calls are recorded too.
    filesCopy($manifest);

    $onOld = callsOn(LEGACY_OLD_BUCKET);
    expect($onOld)->not->toBeEmpty()
        ->and(array_values(array_unique($onOld)))->each->toBeIn(['HeadBucket', 'HeadObject', 'GetObject'])
        ->and(array_filter(calls('CopyObject'), fn (array $c) => $c[1] !== 'prodmee-test'))->toBeEmpty()
        // Five copies read the old bucket as their source (the processing's own copies stay in the new bucket).
        ->and(count(array_filter(calls('CopyObject'), fn (array $c) => str_starts_with((string) $c[2], LEGACY_OLD_BUCKET.'/'))))->toBe(5);
});

test('A1: re-runnable: a file already copied and decided is skipped and nothing is copied again', function () {
    $manifest = importForCopy();
    putOldObjects();
    filesCopy($manifest);
    recordCalls();

    [$code, $out] = filesCopy($manifest);

    expect($code)->toBe(0)->and($out)->toMatch('/total\s*\|\s*0\s*\|\s*5\s*\|\s*0\s*\|\s*0\s*\|\s*0/')
        // Only the bucket check: no file of the old bucket is read again.
        ->and(callsOn(LEGACY_OLD_BUCKET))->toBe(['HeadBucket'])
        ->and(calls('CopyObject'))->toBeEmpty();
});

test('A1: a file missing in the old bucket stays pending and is listed; a later run copies it', function () {
    $manifest = importForCopy();
    $objects = oldObjects();
    unset($objects['projects/10/script/x.pdf']);
    putOldObjects($objects);

    [$code, $out] = filesCopy($manifest);

    expect($code)->toBe(0)->and($out)->toContain('Missing in the old bucket (1)')->toContain('old file #102 (project_document)')
        ->and(statusesAfterCopy()[102])->toBe('pending');

    putOldObjects(['projects/10/script/x.pdf' => pdfBytes()]);
    expect(filesCopy($manifest)[0])->toBe(0)->and(statusesAfterCopy()[102])->toBe('ready');
});

test('A1: the platform\'s content checks reject a file that is not what it claims; listed with its code', function () {
    $manifest = importForCopy();
    putOldObjects(['projects/10/script/x.pdf' => 'this is not a PDF'] + oldObjects());

    [$code, $out] = filesCopy($manifest);

    expect($code)->toBe(0)->and($out)->toContain('Rejected by the content checks (1)')->toContain('old file #102 (project_document): wrong_type')
        ->and(statusesAfterCopy()[102])->toBe('rejected');
});

test('A1: TD-030: an old key outside its own project, or a target the server did not build, fails and is never copied', function (string $field, string $value, string $reason) {
    $path = importForCopy();
    putOldObjects();
    putOldObjects(['projects/11/script/x.pdf' => pdfBytes()]);
    $manifest = readManifest($path);
    foreach ($manifest['files'] as $i => $entry) {
        if ($entry['legacy_key'] === 'projects/10/script/x.pdf') {
            $manifest['files'][$i][$field] = $value;
        }
    }
    file_put_contents($path, json_encode($manifest));
    recordCalls();

    [$code, $out] = filesCopy($path);

    expect($code)->toBe(1)->and($out)->toContain($reason)->toContain('Failed: 1.')
        ->and(statusesAfterCopy()[102])->toBe('pending')
        ->and(array_filter(calls('CopyObject'), fn (array $c) => $c[2] === LEGACY_OLD_BUCKET.'/'.$value))->toBeEmpty();
})->with([
    'another project' => ['legacy_key', 'projects/11/script/x.pdf', 'the manifest\'s old key differs from the file row\'s'],
    'another target' => ['target_key', 'incoming/company-files/elsewhere', 'not the key the server built'],
]);

test('A1: a copy whose SHA-256 differs from the old object is failed, never made ready, and the command exits 1 (ruling 5)', function () {
    $manifest = importForCopy();
    putOldObjects();
    // The fake: the old bucket's GET hands back other bytes than the object the server-side copy
    // reads, so the old checksum never matches the copy's.
    legacyClient()->getHandlerList()->appendSign(function (callable $handler): callable {
        return function (CommandInterface $command, $request = null) use ($handler) {
            $promise = $handler($command, $request);
            if (! $promise instanceof PromiseInterface) {
                throw new LogicException('The S3 handler did not return a promise.');
            }

            return $promise->then(function ($result) use ($command) {
                // The SDK turns SaveAs into the HTTP sink before signing.
                $http = $command['@http'] ?? [];
                $path = is_array($http) ? ($http['sink'] ?? null) : null;
                if ($command->getName() === 'GetObject' && is_string($path)) {
                    file_put_contents($path, 'not the old object');
                }

                return $result;
            });
        };
    }, 'legacy-test-other-bytes');

    [$code, $out] = filesCopy($manifest);

    expect($code)->toBe(1)
        ->and($out)->toMatch('/total\s*\|\s*0\s*\|\s*0\s*\|\s*0\s*\|\s*0\s*\|\s*5/')
        ->and(substr_count($out, "the copy's SHA-256 differs from the old object's"))->toBe(5)
        ->and(importedStatuses())->each->toBe('pending');
    inCompany(importedCompany(), function () {
        // The copies are removed again; nothing is processed and no cover is set.
        foreach ([101, 102, 103, 105] as $old) {
            $file = CompanyFile::query()->findOrFail(legacyNew('project_files', $old));
            expect(app(ObjectStore::class)->head($file->incomingKey()))->toBeNull()
                ->and(app(ObjectStore::class)->head($file->originalKey()))->toBeNull();
        }
        expect(app(ObjectStore::class)->head(CompanyFile::query()->findOrFail(legacyNew('project_files', 106))->originalKey()))->toBeNull()
            ->and(Project::query()->findOrFail(legacyNew('projects', 10))->cover_file_id)->toBeNull();
    });
});

test('A1: the dry run checks every file and copies or writes nothing', function () {
    $manifest = importForCopy();
    putOldObjects();
    $before = tableCounts();
    recordCalls();

    [$code, $out] = filesCopy($manifest, ['--dry-run' => true]);

    expect($code)->toBe(0)->and($out)->toContain('DRY RUN')->toContain('Dry run: nothing copied.')
        ->and(tableCounts())->toBe($before)
        ->and(array_filter(calls(), fn (array $c) => in_array($c[0], ['CopyObject', 'PutObject', 'DeleteObject'], true)))->toBeEmpty();
});

test('A1: it refuses outside local and production, its own bucket as the old one, another export\'s manifest and a missing bucket', function () {
    $manifest = importForCopy();

    app()->detectEnvironment(fn () => 'staging');
    [$code, $out] = filesCopy($manifest);
    expect($code)->toBe(1)->and($out)->toContain('only in the local and production');
    asLocal();
    expect(Artisan::call('legacy:files-copy', ['--manifest' => $manifest, '--old-bucket' => 'prodmee-test']))->toBe(1)
        ->and(Artisan::output())->toContain('the platform\'s own files bucket');
    expect(Artisan::call('legacy:files-copy', ['--manifest' => $manifest]))->toBe(1)->and(Artisan::output())->toContain('--old-bucket is required');
    $other = readManifest($manifest);
    $other['source_export'] = '202601010000';
    file_put_contents($manifest, json_encode($other));
    [$code, $out] = filesCopy($manifest);
    expect($code)->toBe(1)->and($out)->toContain('not the import of export 202601010000');
    // A bucket that does not exist (or cannot be read) refuses the run; it never reports every file missing.
    expect(Artisan::call('legacy:files-copy', ['--manifest' => $manifest, '--old-bucket' => 'prodmee-test-no-such-bucket']))->toBe(1)
        ->and(Artisan::output())->toContain('The old bucket cannot be read (HTTP 404)');
    expect(importedStatuses())->each->toBe('pending');
});

test('A2: the export comes from the handover bucket into a temporary folder that is removed; the manifest goes back there', function () {
    $client = legacyClient();
    $dir = legacyExport();
    foreach (glob($dir.'/*.json') ?: [] as $file) {
        $client->putObject(['Bucket' => LEGACY_HANDOVER_BUCKET, 'Key' => 'exports/'.LEGACY_SUFFIX.'/'.basename($file), 'Body' => (string) file_get_contents($file)]);
    }
    putOldObjects();
    $before = glob(sys_get_temp_dir().'/prodmee-export-*') ?: [];
    recordCalls();

    [$code] = legacyImport('s3://'.LEGACY_HANDOVER_BUCKET.'/exports/'.LEGACY_SUFFIX.'/', ['--manifest' => 's3://'.LEGACY_HANDOVER_BUCKET.'/manifests/'.LEGACY_SUFFIX.'.json']);

    expect($code)->toBe(0)->and(glob(sys_get_temp_dir().'/prodmee-export-*') ?: [])->toBe($before)
        // The tables the import ignores (here the cache) are never downloaded.
        ->and(count(array_filter(calls('GetObject'), fn (array $c) => $c[1] === LEGACY_HANDOVER_BUCKET)))->toBe(13);
    [$code, $out] = filesCopy('s3://'.LEGACY_HANDOVER_BUCKET.'/manifests/'.LEGACY_SUFFIX.'.json');
    expect($code)->toBe(0)->and($out)->toContain('Failed: 0.')->and(importedStatuses())->each->toBe('ready');
});

test('A2: an export in the handover bucket with a table of secrets is refused before any file is downloaded', function () {
    $client = legacyClient();
    foreach (glob(legacyExport().'/*.json') ?: [] as $file) {
        $client->putObject(['Bucket' => LEGACY_HANDOVER_BUCKET, 'Key' => 'exports/x/'.basename($file), 'Body' => (string) file_get_contents($file)]);
    }
    $client->putObject(['Bucket' => LEGACY_HANDOVER_BUCKET, 'Key' => 'exports/x/sessions_'.LEGACY_SUFFIX.'.json', 'Body' => 'secret']);
    recordCalls();

    [$code, $out] = legacyImport('s3://'.LEGACY_HANDOVER_BUCKET.'/exports/x/');

    expect($code)->toBe(1)->and($out)->toContain('tables with secrets')->toContain('sessions_'.LEGACY_SUFFIX.'.json')
        ->and(callsOn(LEGACY_HANDOVER_BUCKET))->toBe(['ListObjectsV2'])
        ->and(Company::query()->count())->toBe(0);
});
