<?php

namespace App\Domain\Tenancy\Http\Controllers;

use App\Domain\Platform\Services\Exceptions\UploadMissing;
use App\Domain\Platform\Services\Exceptions\UploadNotFound;
use App\Domain\Platform\Services\Exceptions\UploadNotPending;
use App\Domain\Platform\Services\Exceptions\UploadTooLarge;
use App\Domain\Platform\Services\Exceptions\UploadWrongType;
use App\Domain\Platform\Services\Files;
use App\Domain\Platform\Services\Http\UploadStateResource;
use App\Domain\Platform\Services\Http\UploadTicketResource;
use App\Domain\Tenancy\Actions\CompanyLogo;
use App\Domain\Tenancy\Http\Requests\CompanyLogoUploadRequest;
use App\Domain\Tenancy\Models\Company;
use App\Http\Controllers\Controller;
use App\Support\Api\Attributes\ApiErrors;
use App\Support\Api\RateLimited;
use App\Support\Tenancy\CurrentCompany;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

/**
 * The logo of the company named in X-Company (owners and admins). The file is uploaded straight to
 * storage (D4) and belongs to the company (company_files, fail-closed scope).
 */
final class CompanyLogoController extends Controller
{
    public function __construct(private readonly Files $files, private readonly CurrentCompany $current) {}

    /**
     * Ask to upload a new logo. Post `fields` and then the file to `url`, then confirm.
     */
    #[ApiErrors(RateLimited::class)]
    public function store(CompanyLogoUploadRequest $request): JsonResponse
    {
        Gate::authorize('update', $this->company());
        $ticket = $this->files->requestUpload(CompanyLogo::COLLECTION, $request->contentType(), $request->sizeBytes(), self::actor($request));

        return (new UploadTicketResource($ticket))->response()->setStatusCode(201);
    }

    /**
     * Confirm that the logo reached storage. It is checked, then processed; poll until `ready`.
     */
    #[ApiErrors(UploadNotFound::class, UploadNotPending::class, UploadMissing::class, UploadTooLarge::class, UploadWrongType::class)]
    public function confirm(Request $request, string $upload): JsonResponse
    {
        Gate::authorize('update', $this->company());
        $state = $this->files->confirmUpload(CompanyLogo::COLLECTION, $upload, self::actor($request));

        return (new UploadStateResource($state))->response()->setStatusCode(202);
    }

    /**
     * Where your logo upload stands: pending, processing, ready or rejected.
     */
    #[ApiErrors(UploadNotFound::class)]
    public function show(Request $request, string $upload): UploadStateResource
    {
        Gate::authorize('update', $this->company());

        return new UploadStateResource($this->files->uploadState(CompanyLogo::COLLECTION, $upload, self::actor($request)));
    }

    /**
     * Remove the company's logo.
     */
    public function destroy(Request $request, CompanyLogo $logo): Response
    {
        $company = $this->company();
        Gate::authorize('update', $company);
        $logo->remove($company, self::actor($request));

        return response()->noContent();
    }

    private function company(): Company
    {
        return Company::query()->findOrFail($this->current->require());
    }

    private static function actor(Request $request): string
    {
        $id = $request->user()?->getAuthIdentifier();
        assert(is_string($id));

        return $id;
    }
}
