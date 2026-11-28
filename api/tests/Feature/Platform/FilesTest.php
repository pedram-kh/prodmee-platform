<?php

use App\Domain\Identity\Models\User;
use App\Domain\Platform\Models\CompanyFile;
use App\Domain\Platform\Models\UserFile;
use App\Domain\Platform\Services\Exceptions\UploadMissing;
use App\Domain\Platform\Services\Exceptions\UploadNotFound;
use App\Domain\Platform\Services\Exceptions\UploadNotPending;
use App\Domain\Platform\Services\Exceptions\UploadTooLarge;
use App\Domain\Platform\Services\Exceptions\UploadWrongType;
use App\Domain\Platform\Services\Files;
use App\Domain\Platform\Services\UploadTicket;
use App\Domain\Platform\Storage\ObjectStore;
use App\Support\Api\RateLimited;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Testing\PendingCommand;

use function Pest\Laravel\travelTo;

/*
| The files core (P1-04 S1): upload request, confirmation, processing in the worker (the queue is
| sync in tests), image URLs. Real objects in the SeaweedFS test bucket.
*/

/** @var list<array{string, string}> */
$ready = [];

beforeEach(function () use (&$ready) {
    $ready = [];
    app(Files::class)->onReady('profile_photo', function (string $fileId, string $ownerId) use (&$ready) {
        $ready[] = [$fileId, $ownerId];
    });
    app(Files::class)->onReady('company_logo', function (string $fileId, string $ownerId) use (&$ready) {
        $ready[] = [$fileId, $ownerId];
    });
});

afterEach(fn () => clearStoragePrefixes('user-files/', 'company-files/'));

function files(): Files
{
    return app(Files::class);
}

/** Request an upload as $user and post $bytes to storage. */
function uploadPhoto(User $user, string $bytes, string $type = 'image/jpeg', ?int $declared = null): UploadTicket
{
    $ticket = files()->requestUpload('profile_photo', $type, $declared ?? strlen($bytes), $user->id);
    expect(postUploadForm($ticket->url, $ticket->fields, $bytes, $type))->toBe(204);

    return $ticket;
}

function storedObject(string $key): ?string
{
    return app(ObjectStore::class)->get($key);
}

test('requesting an upload returns a policy bound to a server-built key with no user input', function () {
    $user = User::factory()->create();
    $ticket = files()->requestUpload('profile_photo', 'image/jpeg', 1234, $user->id);

    $file = UserFile::query()->findOrFail($ticket->id);
    expect($file->s3_key)->toBe('user-files/'.$user->id.'/'.$file->id)
        // TD-027 (Staging S-02): incoming objects live under one prefix, for the lifecycle rule.
        ->and($ticket->fields['key'])->toBe('incoming/'.$file->s3_key)
        ->and($ticket->fields['Content-Type'])->toBe('image/jpeg')
        ->and($file->status->value)->toBe('pending')
        ->and($file->user_id)->toBe($user->id);

    /** @var array{conditions: list<mixed>} $policy */
    $policy = json_decode(base64_decode($ticket->fields['Policy']), true);
    expect($policy['conditions'])->toContain(['eq', '$key', 'incoming/'.$file->s3_key])
        ->toContain(['eq', '$Content-Type', 'image/jpeg'])
        ->toContain(['content-length-range', 1, 1234]);
});

test('confirm rejects a missing object', function () {
    $user = User::factory()->create();
    $ticket = files()->requestUpload('profile_photo', 'image/jpeg', 1000, $user->id);

    expect(fn () => files()->confirmUpload('profile_photo', $ticket->id, $user->id))->toThrow(UploadMissing::class);
    $file = UserFile::query()->findOrFail($ticket->id);
    expect($file->status->value)->toBe('rejected')
        ->and($file->rejection_reason?->value)->toBe('missing');
});

test('confirm rejects an object larger than the collection allows', function () {
    $user = User::factory()->create();
    config(['prodmee.files.collections.profile_photo.max_bytes' => 1000]);
    $ticket = uploadPhoto($user, "\xFF\xD8\xFF".str_repeat('x', 1500), declared: 2000);

    expect(fn () => files()->confirmUpload('profile_photo', $ticket->id, $user->id))->toThrow(UploadTooLarge::class);
    $file = UserFile::query()->findOrFail($ticket->id);
    expect($file->rejection_reason?->value)->toBe('too_large')
        ->and(storedObject($file->incomingKey()))->toBeNull();
});

test('confirm rejects bytes that are not the declared type (HTML named png)', function () {
    $user = User::factory()->create();
    $ticket = uploadPhoto($user, fixtureImage('not-an-image.png'), 'image/png');

    expect(fn () => files()->confirmUpload('profile_photo', $ticket->id, $user->id))->toThrow(UploadWrongType::class);
    $file = UserFile::query()->findOrFail($ticket->id);
    expect($file->rejection_reason?->value)->toBe('wrong_type')
        ->and(storedObject($file->incomingKey()))->toBeNull();
});

test('confirm by another user is 404, and a second confirm is 409', function () {
    $user = User::factory()->create();
    $other = User::factory()->create();
    $ticket = uploadPhoto($user, fixtureImage('photo-exif.jpg'));

    expect(fn () => files()->confirmUpload('profile_photo', $ticket->id, $other->id))->toThrow(UploadNotFound::class);
    expect(fn () => files()->uploadState('profile_photo', $ticket->id, $other->id))->toThrow(UploadNotFound::class);

    files()->confirmUpload('profile_photo', $ticket->id, $user->id);
    expect(fn () => files()->confirmUpload('profile_photo', $ticket->id, $user->id))->toThrow(UploadNotPending::class);
});

test('processing writes lg and sm WebP variants, applies EXIF orientation and keeps no EXIF', function () use (&$ready) {
    $user = User::factory()->create();
    $ticket = uploadPhoto($user, fixtureImage('photo-exif.jpg'));

    $state = files()->confirmUpload('profile_photo', $ticket->id, $user->id);
    expect($state->status)->toBe('ready')->and($state->urls)->not->toBeNull();

    $file = UserFile::query()->findOrFail($ticket->id);
    expect($file->mime_type)->toBe('image/webp')
        ->and($file->meta)->toBe(['width' => 100, 'height' => 200, 'variants' => ['lg', 'sm']])
        ->and(storedObject($file->incomingKey()))->toBeNull()
        ->and($ready)->toBe([[$file->id, $user->id]]);

    $lg = storedObject($file->variantKey('lg'));
    assert(is_string($lg));
    $info = getimagesizefromstring($lg);
    assert($info !== false);
    expect($info[2])->toBe(IMAGETYPE_WEBP)->and([$info[0], $info[1]])->toBe([100, 100])
        ->and(str_contains($lg, 'Exif'))->toBeFalse()
        ->and(str_contains($lg, 'EXIF'))->toBeFalse();

    // Orientation 6: the source's left (red) half is on top once upright, so the top-right corner
    // is red; without the rotation it would be blue.
    $image = imagecreatefromstring($lg);
    assert($image instanceof GdImage);
    $color = imagecolorat($image, 95, 5);
    assert(is_int($color));
    $rgb = imagecolorsforindex($image, $color);
    expect($rgb['red'])->toBeGreaterThan(150)->and($rgb['blue'])->toBeLessThan(100);

    // The URL serves the variant as WebP, inline.
    assert($state->urls !== null);
    $get = Http::get($state->urls->lg);
    expect($get->status())->toBe(200)->and($get->header('Content-Type'))->toBe('image/webp');
});

test('a logo keeps its aspect ratio and is never upscaled', function () {
    $owner = User::factory()->create();
    $company = makeCompany();
    $state = inCompany($company, function () use ($owner) {
        $bytes = fixtureImage('logo.png');
        $ticket = files()->requestUpload('company_logo', 'image/png', strlen($bytes), $owner->id);
        expect(postUploadForm($ticket->url, $ticket->fields, $bytes, 'image/png'))->toBe(204);

        return files()->confirmUpload('company_logo', $ticket->id, $owner->id);
    });

    expect($state->status)->toBe('ready');
    $file = inCompany($company, fn () => CompanyFile::query()->findOrFail($state->id));
    expect($file->s3_key)->toBe('company-files/'.$company->id.'/'.$file->id);
    $sm = getimagesizefromstring((string) storedObject($file->variantKey('sm')));
    $lg = getimagesizefromstring((string) storedObject($file->variantKey('lg')));
    assert($sm !== false && $lg !== false);
    expect([$lg[0], $lg[1]])->toBe([300, 200])->and([$sm[0], $sm[1]])->toBe([128, 85]);
});

test('processing rejects an undecodable image, an image over 40 MP and a side over 8,000 px, and deletes the incoming object', function (string $fixture, string $type, string $reason) {
    $user = User::factory()->create();
    $ticket = uploadPhoto($user, fixtureImage($fixture), $type);

    $state = files()->confirmUpload('profile_photo', $ticket->id, $user->id);

    $file = UserFile::query()->findOrFail($ticket->id);
    expect($state->status)->toBe('rejected')
        ->and($state->reason)->toBe($reason)
        ->and($file->variants())->toBe([])
        ->and(storedObject($file->incomingKey()))->toBeNull();
})->with([
    'undecodable' => ['broken.jpg', 'image/jpeg', 'undecodable'],
    'pixel bomb (100 MP)' => ['bomb.png', 'image/png', 'too_many_pixels'],
    'side over 8,000 px' => ['wide.png', 'image/png', 'too_many_pixels'],
]);

test('image URLs are stable within a time window and change in the next', function () {
    $user = User::factory()->create();
    $ticket = uploadPhoto($user, fixtureImage('plain.webp'), 'image/webp');
    files()->confirmUpload('profile_photo', $ticket->id, $user->id);

    travelTo(now()->setTime(10, 0, 30));
    $first = files()->imageUrls('profile_photo', $ticket->id);
    travelTo(now()->setTime(10, 4, 50));
    $same = files()->imageUrls('profile_photo', $ticket->id);
    travelTo(now()->setTime(10, 5, 1));
    $next = files()->imageUrls('profile_photo', $ticket->id);

    expect($first?->lg)->toBe($same?->lg)
        ->and($next?->lg)->not->toBe($first?->lg)
        ->and($first?->lg)->toContain('X-Amz-Expires=900');
});

test('upload requests are rate-limited per user per collection', function () {
    $user = User::factory()->create();
    RateLimiter::clear('uploads:profile_photo:'.$user->id);
    for ($i = 0; $i < 20; $i++) {
        files()->requestUpload('profile_photo', 'image/jpeg', 100, $user->id);
    }

    expect(fn () => files()->requestUpload('profile_photo', 'image/jpeg', 100, $user->id))->toThrow(RateLimited::class);
    expect(fn () => files()->requestUpload('profile_photo', 'image/jpeg', 100, User::factory()->create()->id))->not->toThrow(RateLimited::class);
});

test('files:check-worker processes a generated image through the queue and leaves no object behind', function () {
    $command = Pest\Laravel\artisan('files:check-worker', ['--timeout' => 5]);
    assert($command instanceof PendingCommand);
    $command->expectsOutputToContain('40×40 WebP')->assertSuccessful();

    $store = app(ObjectStore::class);
    $left = $store->client()->listObjectsV2(['Bucket' => $store->bucket(), 'Prefix' => 'healthchecks/'])['KeyCount'] ?? 0;
    expect($left)->toBe(0);
});
