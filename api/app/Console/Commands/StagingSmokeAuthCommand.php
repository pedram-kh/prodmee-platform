<?php

namespace App\Console\Commands;

use App\Domain\Identity\Models\User;
use App\Domain\Tenancy\Queries\MyCompanies;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;

/**
 * Staging S-02, ruling C1: an authenticated API call through CloudFront succeeds and is never served
 * from CloudFront's cache.
 *
 * Runs inside a one-off task of the deploy (never on a laptop): mints a five-minute token for a seed
 * account, calls `GET /api/v1/me` (the Authorization header) and `GET /api/v1/projects` (Authorization
 * and X-Company) at the staging origin twice each, checks 200 and that `X-Cache` is never a hit, then
 * deletes the token. Prints status codes and the X-Cache header only, never the token.
 *
 * Refuses unless APP_ENV=staging. Before the seed exists it reports SKIP and exits 0 (the first deploy).
 *
 * The company for X-Company is the one the account actively owns (its own memberships, allowlist row
 * X10), never one found by name: a company renamed in the app must not fail a deploy (CH-007 deploy,
 * ruling B; "Lumen Pictures" was renamed on staging). Owning none, or more than one, fails with a
 * message naming the account, before any call.
 */
final class StagingSmokeAuthCommand extends Command
{
    protected $signature = 'staging:smoke-auth
        {--origin= : The staging address, https://…}
        {--email=olivia@example.test : A seed account (staging:seed)}';

    protected $description = 'Staging only: an authenticated call through CloudFront, never a cache hit (C1)';

    public function handle(): int
    {
        if (! $this->laravel->environment('staging')) {
            $this->error('staging:smoke-auth runs only when APP_ENV=staging.');

            return self::FAILURE;
        }
        $origin = rtrim((string) $this->option('origin'), '/');
        if (preg_match('#^https://[a-z0-9.-]+$#', $origin) !== 1) {
            $this->error('--origin must be the staging address, https://…');

            return self::FAILURE;
        }
        $user = User::query()->where('email', (string) $this->option('email'))->first();
        if ($user === null) {
            $this->line('SKIP authenticated call: no seed account yet (run staging:seed).');

            return self::SUCCESS;
        }
        $owned = array_values(array_filter(
            app(MyCompanies::class)->for($user->id),
            fn (array $company): bool => $company['role'] === 'owner',
        ));
        if (count($owned) !== 1) {
            $this->error(sprintf(
                'FAIL %s actively owns %d companies; the check needs exactly one (staging:seed makes it the owner of one).',
                $user->email,
                count($owned),
            ));

            return self::FAILURE;
        }
        $companyId = $owned[0]['id'];

        $token = $user->createToken('staging-smoke', ['*'], now()->addMinutes(5));
        $failed = false;
        try {
            foreach ([['/api/v1/me', []], ['/api/v1/projects', ['X-Company' => $companyId]]] as [$path, $headers]) {
                foreach ([1, 2] as $attempt) {
                    $response = Http::timeout(20)
                        ->withToken($token->plainTextToken)
                        ->withHeaders($headers + ['Accept' => 'application/json'])
                        ->get($origin.$path);
                    $cache = (string) $response->header('X-Cache');
                    $ok = $response->status() === 200 && ! str_contains(strtolower($cache), 'hit');
                    $failed = $failed || ! $ok;
                    $this->line(sprintf('%s %s attempt %d: %d, X-Cache: %s', $ok ? 'PASS' : 'FAIL', $path, $attempt, $response->status(), $cache === '' ? '(none)' : $cache));
                }
            }
        } finally {
            $token->accessToken->delete();
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
