<?php

namespace App\Console\Legacy;

use Aws\S3\S3Client;

/**
 * S3 clients for the import's two outside buckets (LEGACY-02): the OLD platform's bucket (read only,
 * `LegacyBucket`) and the handover bucket (`HandoverBucket`: the export in, the manifest out). Built
 * from the application's own S3 settings (credentials, endpoint), so in production they are the task
 * role's. One client per bucket and region for the life of the process.
 */
final class LegacyBuckets
{
    /** @var array<string, LegacyBucket> */
    private array $old = [];

    /** @var array<string, HandoverBucket> */
    private array $handover = [];

    public function old(string $bucket, ?string $region = null): LegacyBucket
    {
        return $this->old[$bucket.'@'.($region ?? '')] ??= new LegacyBucket($this->client($region), $bucket);
    }

    public function handover(string $bucket): HandoverBucket
    {
        return $this->handover[$bucket] ??= new HandoverBucket($this->client(null), $bucket);
    }

    /**
     * `s3://<bucket>/<key or prefix>` as [bucket, key], or null for anything else (a local path).
     *
     * @return array{0: string, 1: string}|null
     */
    public static function s3Uri(string $value): ?array
    {
        if (preg_match('#^s3://([a-z0-9][a-z0-9.\-]{1,61}[a-z0-9])/(.*)$#', $value, $m) !== 1) {
            return null;
        }

        return [$m[1], $m[2]];
    }

    private function client(?string $region): S3Client
    {
        /** @var array<string, mixed> $disk */
        $disk = (array) config('filesystems.disks.s3');
        $config = ['version' => 'latest', 'region' => $region ?? (is_string($disk['region'] ?? null) && $disk['region'] !== '' ? $disk['region'] : 'us-east-1')];
        if (is_string($disk['key'] ?? null) && $disk['key'] !== '' && is_string($disk['secret'] ?? null) && $disk['secret'] !== '') {
            $config['credentials'] = ['key' => $disk['key'], 'secret' => $disk['secret']];
        }
        if (is_string($disk['endpoint'] ?? null) && $disk['endpoint'] !== '') {
            $config['endpoint'] = $disk['endpoint'];
            $config['use_path_style_endpoint'] = (bool) ($disk['use_path_style_endpoint'] ?? false);
        }

        return new S3Client($config);
    }
}
