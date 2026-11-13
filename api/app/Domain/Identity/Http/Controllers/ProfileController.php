<?php

namespace App\Domain\Identity\Http\Controllers;

use App\Domain\Identity\Actions\SaveProfile;
use App\Domain\Identity\Http\Requests\ProfilePhotoUploadRequest;
use App\Domain\Identity\Http\Requests\UpdateProfileRequest;
use App\Domain\Identity\Http\Resources\ProfileResource;
use App\Domain\Identity\Models\User;
use App\Domain\Identity\Services\Profiles;
use App\Domain\Platform\Services\Exceptions\UploadMissing;
use App\Domain\Platform\Services\Exceptions\UploadNotFound;
use App\Domain\Platform\Services\Exceptions\UploadNotPending;
use App\Domain\Platform\Services\Exceptions\UploadTooLarge;
use App\Domain\Platform\Services\Exceptions\UploadWrongType;
use App\Domain\Platform\Services\Files;
use App\Domain\Platform\Services\Http\UploadStateResource;
use App\Domain\Platform\Services\Http\UploadTicketResource;
use App\Http\Controllers\Controller;
use App\Support\Api\Attributes\ApiErrors;
use App\Support\Api\RateLimited;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Profiles (P1-04, D2, D3): your own, which you edit; another person's, if you may see it; your
 * photo, uploaded straight to storage (D4).
 */
final class ProfileController extends Controller
{
    public function __construct(private readonly Profiles $profiles, private readonly Files $files) {}

    /**
     * Your profile. Before you first save it, it is built from your account (`saved` is false).
     */
    public function show(Request $request): ProfileResource
    {
        return $this->document(self::me($request)->id);
    }

    /**
     * Save your whole profile: roles, locations and credits are replaced by the lists sent.
     */
    public function update(UpdateProfileRequest $request, SaveProfile $save): ProfileResource
    {
        $user = self::me($request);
        $save($user->id, $request->document());

        return $this->document($user->id);
    }

    /**
     * Ask to upload a new photo. Post `fields` and then the file to `url`, then confirm.
     */
    #[ApiErrors(RateLimited::class)]
    public function requestPhotoUpload(ProfilePhotoUploadRequest $request): JsonResponse
    {
        $ticket = $this->files->requestUpload(Profiles::PHOTO, $request->contentType(), $request->sizeBytes(), self::me($request)->id);

        return (new UploadTicketResource($ticket))->response()->setStatusCode(201);
    }

    /**
     * Confirm that the photo reached storage. It is checked, then processed; poll until `ready`.
     */
    #[ApiErrors(UploadNotFound::class, UploadNotPending::class, UploadMissing::class, UploadTooLarge::class, UploadWrongType::class)]
    public function confirmPhotoUpload(Request $request, string $upload): JsonResponse
    {
        $state = $this->files->confirmUpload(Profiles::PHOTO, $upload, self::me($request)->id);

        return (new UploadStateResource($state))->response()->setStatusCode(202);
    }

    /**
     * Where your photo upload stands: pending, processing, ready or rejected.
     */
    #[ApiErrors(UploadNotFound::class)]
    public function photoUpload(Request $request, string $upload): UploadStateResource
    {
        return new UploadStateResource($this->files->uploadState(Profiles::PHOTO, $upload, self::me($request)->id));
    }

    /**
     * Remove your photo.
     */
    public function removePhoto(Request $request): Response
    {
        $this->profiles->removePhoto(self::me($request)->id);

        return response()->noContent();
    }

    /**
     * Another person's profile: visible if it is yours or public. Otherwise 404.
     */
    public function showUser(Request $request, string $user): ProfileResource
    {
        self::me($request);
        if (! Gate::allows('view', $this->profiles->forPolicy($user))) {
            throw new NotFoundHttpException;
        }

        return $this->document($user);
    }

    private function document(string $userId): ProfileResource
    {
        $document = $this->profiles->document($userId);
        if ($document === null) {
            throw new NotFoundHttpException;
        }

        return new ProfileResource($document);
    }

    private static function me(Request $request): User
    {
        $user = $request->user();
        assert($user instanceof User);

        return $user;
    }
}
