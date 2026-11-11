<?php

namespace App\Support\Health;

use Illuminate\Filesystem\AwsS3V3Adapter;
use Illuminate\Filesystem\FilesystemManager;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Confirms the configured S3 bucket exists and is reachable with S3 HeadBucket.
 * It never writes, so health checks create no objects (P0-01 plan, S3).
 */
final class StorageCheck implements HealthCheck
{
    public function __construct(private readonly FilesystemManager $storage) {}

    public function name(): string
    {
        return 'storage';
    }

    public function passes(): bool
    {
        try {
            $disk = $this->storage->disk('s3');

            if (! $disk instanceof AwsS3V3Adapter) {
                return false;
            }

            $bucket = $disk->getConfig()['bucket'] ?? null;

            if (! is_string($bucket) || $bucket === '') {
                return false;
            }

            $disk->getClient()->headBucket([
                'Bucket' => $bucket,
                '@http' => ['connect_timeout' => 2, 'timeout' => 3],
            ]);

            return true;
        } catch (Throwable $e) {
            Log::warning('Health check failed', ['check' => $this->name(), 'exception' => $e::class, 'message' => $e->getMessage()]);

            return false;
        }
    }
}
