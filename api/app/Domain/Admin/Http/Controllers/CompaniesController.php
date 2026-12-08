<?php

namespace App\Domain\Admin\Http\Controllers;

use App\Domain\Admin\Http\Requests\AdminListRequest;
use App\Domain\Admin\Http\Requests\CreateCompanyRequest;
use App\Domain\Admin\Http\Resources\AdminCompanyResource;
use App\Domain\Admin\Http\Resources\AdminCompanyView;
use App\Domain\Platform\Services\Flags;
use App\Domain\Sicala\Services\PlatformUsage;
use App\Domain\Tenancy\Services\AdminCompanies;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * The console's companies (P1-07, D3, D4): find, create, suspend, reactivate. **About** a company
 * (name, status, owners, member count, usage totals, flags), never **into** it (AdminArchTest).
 */
final class CompaniesController extends Controller
{
    public function __construct(private readonly AdminCompanies $companies) {}

    /**
     * Companies, newest first; `query` searches name and slug.
     *
     * @response array{data: list<array{id: string, name: string, slug: string, status: string, createdAt: string, members: int, owners: list<array{id: string, name: string, displayName: string, email: string}>}>, meta: array{nextCursor: string|null}}
     */
    public function index(AdminListRequest $request): JsonResponse
    {
        $page = $this->companies->page($request->filter('query'), $request->filter('cursor'), $request->limit());

        return response()->json(['data' => $page['items'], 'meta' => ['nextCursor' => $page['nextCursor']]]);
    }

    /**
     * One company: owners, members, this month's Sícala usage by model, and its flag values.
     *
     * @response array{data: array{id: string, name: string, slug: string, status: string, createdAt: string, members: int, owners: list<array{id: string, name: string, displayName: string, email: string}>, usage: array{month: string, totals: array{calls: int, inputTokens: int, outputTokens: int, cacheReadTokens: int, cacheWriteTokens: int, costMicros: int, platformCostMicros: int}, byModel: list<array{model: string, calls: int, costMicros: int}>}, flags: list<array{flag: string, scope: string, value: bool}>, storage: array{quotaBytes: int|null, defaultBytes: int}}}
     */
    public function show(string $company, PlatformUsage $usage, Flags $flags): JsonResponse
    {
        $found = $this->companies->find($company) ?? throw new NotFoundHttpException;
        $month = $usage->month(now(), $found['id']);
        $flagValues = [];
        foreach ($flags->overview($found['id']) as $flag) {
            // CH-012: a `global_company` flag shows the company's own setting (true: follows the global value).
            if ($flag['scope'] !== 'global') {
                $flagValues[] = ['flag' => $flag['flag'], 'scope' => $flag['scope'], 'value' => $flags->setting($flag['flag'], $found['id'])];
            }
        }

        return response()->json(['data' => [
            ...$found,
            'usage' => [
                'month' => $month['month'],
                'totals' => $month['totals'],
                'byModel' => array_map(fn (array $r): array => ['model' => $r['model'], 'calls' => $r['calls'], 'costMicros' => $r['costMicros']], $month['rows']),
            ],
            'flags' => $flagValues,
            // P2-05 (D-B6): the company's own storage quota (null: the platform default).
            'storage' => $this->companies->storage($found['id']),
        ]]);
    }

    /**
     * Set a company's storage quota in gigabytes, or null for the platform default (P2-05, D-B6).
     * Existing files are kept; only new uploads are refused past it. Needs a fresh second factor.
     *
     * @response array{data: array{quotaBytes: int|null, defaultBytes: int}}
     */
    public function storageQuota(Request $request, string $company): JsonResponse
    {
        $found = $this->companies->find($company) ?? throw new NotFoundHttpException;
        $request->validate(['gigabytes' => ['present', 'nullable', 'integer', 'min:1', 'max:100000']]);
        $gigabytes = $request->input('gigabytes');
        $this->companies->setStorageQuota($found['id'], is_numeric($gigabytes) ? (int) $gigabytes : null, self::actor($request));

        return response()->json(['data' => $this->companies->storage($found['id'])]);
    }

    /**
     * Create a company with its first owner. A new owner gets an invited account and the "added to
     * a company" email; they sign in with an email code. Needs a fresh second factor.
     */
    public function store(CreateCompanyRequest $request): JsonResponse
    {
        $id = $this->companies->create($request->companyName(), $request->ownerEmail(), $request->ownerName(), $request->ownerLocale(), self::actor($request));
        $company = $this->companies->find($id) ?? throw new NotFoundHttpException;

        return (new AdminCompanyResource(AdminCompanyView::of($company)))->response()->setStatusCode(201);
    }

    /**
     * Suspend a company: its members are refused on their next request; its owners are told. Needs a fresh second factor.
     *
     * @response array{data: array{id: string, name: string, slug: string, status: string, createdAt: string, members: int, owners: list<array{id: string, name: string, displayName: string, email: string}>}}
     */
    public function suspend(Request $request, string $company): JsonResponse
    {
        return $this->setSuspended($request, $company, true);
    }

    /**
     * Reactivate a suspended company; its owners are told. Needs a fresh second factor.
     *
     * @response array{data: array{id: string, name: string, slug: string, status: string, createdAt: string, members: int, owners: list<array{id: string, name: string, displayName: string, email: string}>}}
     */
    public function reactivate(Request $request, string $company): JsonResponse
    {
        return $this->setSuspended($request, $company, false);
    }

    private function setSuspended(Request $request, string $company, bool $suspended): JsonResponse
    {
        if ($this->companies->find($company) === null) {
            throw new NotFoundHttpException;
        }
        $this->companies->setSuspended($company, $suspended, self::actor($request));

        return response()->json(['data' => $this->companies->find($company)]);
    }

    private static function actor(Request $request): string
    {
        $id = $request->user()?->getAuthIdentifier();

        return is_string($id) ? $id : '';
    }
}
