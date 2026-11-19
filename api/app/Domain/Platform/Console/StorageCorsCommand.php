<?php

namespace App\Domain\Platform\Console;

use App\Domain\Platform\Storage\ObjectStore;
use Illuminate\Console\Command;

/**
 * Sets the files bucket's CORS rule to the web origins only (P1-04, P12 = A): POST for browser
 * uploads, GET for images. Never "*". Production sets the same rule in Terraform (TD-007).
 */
final class StorageCorsCommand extends Command
{
    protected $signature = 'storage:cors {--dry-run : Show the rule without applying it}';

    protected $description = 'Set the files bucket CORS rule to the configured web origins';

    public function handle(ObjectStore $store): int
    {
        $origins = self::origins();
        if ($origins === []) {
            $this->error('No web origin is configured (WEB_URL, CORS_ALLOWED_ORIGINS).');

            return self::FAILURE;
        }
        $rule = [
            'AllowedOrigins' => $origins,
            // P2-05 (D-B6): PUT for a video's parts, and the browser must read each part's ETag.
            'AllowedMethods' => ['POST', 'GET', 'PUT'],
            'AllowedHeaders' => ['content-type'],
            'ExposeHeaders' => ['ETag'],
            'MaxAgeSeconds' => 300,
        ];

        $this->line('Bucket: '.$store->bucket());
        $this->line('Origins: '.implode(', ', $origins));
        $this->line('Methods: POST, GET, PUT · Headers: content-type · Exposed: ETag');
        if ($this->option('dry-run')) {
            $this->info('Dry run: nothing applied.');

            return self::SUCCESS;
        }

        $store->client()->putBucketCors(['Bucket' => $store->bucket(), 'CORSConfiguration' => ['CORSRules' => [$rule]]]);
        $this->info('Applied.');

        return self::SUCCESS;
    }

    /** @return list<string> distinct http(s) origins, never "*" */
    public static function origins(): array
    {
        $web = config('app.web_url');
        $cors = config('cors.allowed_origins');
        $candidates = [is_string($web) ? $web : '', ...(is_array($cors) ? $cors : [])];

        $origins = [];
        foreach ($candidates as $candidate) {
            if (! is_string($candidate) || ! preg_match('#^https?://[^/*\s]+$#', rtrim($candidate, '/'))) {
                continue;
            }
            $origins[] = rtrim($candidate, '/');
        }

        return array_values(array_unique($origins));
    }
}
