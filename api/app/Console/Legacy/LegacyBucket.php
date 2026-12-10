<?php

namespace App\Console\Legacy;

use Aws\S3\Exception\S3Exception;
use Aws\S3\S3Client;
use RuntimeException;

/**
 * The OLD platform's S3 bucket (LEGACY-02 A1), read only. This class has no call that writes,
 * deletes or tags: HEAD and GET only (a test records every call made against the old bucket). The
 * copy itself is a call on the NEW bucket (`ObjectStore::copyFromBucket`), which reads the old
 * object as its source. In production the task role has `s3:GetObject` and `s3:ListBucket` on the
 * old bucket only, as a separate policy the runbook removes after the rollback window.
 */
final class LegacyBucket
{
    public function __construct(private readonly S3Client $client, public readonly string $bucket) {}

    public function client(): S3Client
    {
        return $this->client;
    }

    /**
     * The bucket answers to this role (HEAD of the bucket, allowed by `s3:ListBucket`). Checked before
     * any file, so a bucket that is missing or not readable refuses the run instead of reporting
     * every file as missing.
     *
     * @throws LegacyRefused
     */
    public function assertReadable(): void
    {
        try {
            $this->client->headBucket(['Bucket' => $this->bucket]);
        } catch (S3Exception $e) {
            throw new LegacyRefused('The old bucket cannot be read (HTTP '.($e->getStatusCode() ?? 0).'): check its name, its region (--old-region) and the read-only policy.');
        }
    }

    /** The object's size, or null when it does not exist. */
    public function size(string $key): ?int
    {
        try {
            $result = $this->client->headObject(['Bucket' => $this->bucket, 'Key' => $key]);
        } catch (S3Exception $e) {
            if ($e->getStatusCode() === 404) {
                return null;
            }
            throw $e;
        }
        $size = $result['ContentLength'];

        return is_numeric($size) ? (int) $size : 0;
    }

    /** SHA-256 of the object, streamed to a temporary file (removed afterwards); null when it does not exist. */
    public function sha256(string $key): ?string
    {
        $path = tempnam(sys_get_temp_dir(), 'prodmee-legacy-');
        if ($path === false) {
            throw new RuntimeException('no temporary file');
        }
        try {
            $this->client->getObject(['Bucket' => $this->bucket, 'Key' => $key, 'SaveAs' => $path]);

            return (string) hash_file('sha256', $path);
        } catch (S3Exception $e) {
            if ($e->getStatusCode() === 404) {
                return null;
            }
            throw $e;
        } finally {
            @unlink($path);
        }
    }
}
