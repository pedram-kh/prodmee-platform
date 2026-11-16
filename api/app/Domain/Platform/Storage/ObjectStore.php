<?php

namespace App\Domain\Platform\Storage;

use Aws\S3\Exception\S3Exception;
use Aws\S3\PostObjectV4;
use Aws\S3\S3Client;
use Illuminate\Filesystem\AwsS3V3Adapter;
use Illuminate\Filesystem\FilesystemManager;
use Psr\Http\Message\StreamInterface;
use RuntimeException;

/**
 * The S3 bucket, used directly through the SDK so that failures raise (the disk's 'throw' => false
 * is kept for the health check only; plan T3). Inventory I4: uploads use a presigned POST policy,
 * because a presigned PUT signs only the host and enforces neither size nor type.
 */
final class ObjectStore
{
    public function __construct(private readonly FilesystemManager $filesystems) {}

    public function client(): S3Client
    {
        return $this->disk()->getClient();
    }

    public function bucket(): string
    {
        $bucket = $this->disk()->getConfig()['bucket'] ?? null;
        if (! is_string($bucket) || $bucket === '') {
            throw new RuntimeException('The s3 disk has no bucket.');
        }

        return $bucket;
    }

    /**
     * A browser upload form for exactly this key and type, and at most $maxBytes.
     *
     * @return array{url: string, fields: array<string, string>}
     */
    public function uploadForm(string $key, string $type, int $maxBytes, int $ttlSeconds): array
    {
        $bucket = $this->bucket();
        $post = new PostObjectV4(
            $this->client(),
            $bucket,
            ['key' => $key, 'Content-Type' => $type],
            [
                ['bucket' => $bucket],
                ['eq', '$key', $key],
                ['eq', '$Content-Type', $type],
                ['content-length-range', 1, $maxBytes],
            ],
            '+'.$ttlSeconds.' seconds',
        );

        /** @var array<string, string> $fields */
        $fields = $post->getFormInputs();
        $action = $post->getFormAttributes()['action'] ?? null;
        assert(is_string($action));

        return ['url' => $action, 'fields' => $fields];
    }

    /** @return array{size: int}|null null when the object does not exist */
    public function head(string $key): ?array
    {
        try {
            $result = $this->client()->headObject(['Bucket' => $this->bucket(), 'Key' => $key]);
        } catch (S3Exception $e) {
            if ($e->getStatusCode() === 404) {
                return null;
            }
            throw $e;
        }

        $size = $result['ContentLength'];

        return ['size' => is_numeric($size) ? (int) $size : 0];
    }

    /** The first $length bytes of an object (a ranged GET; inventory I4). */
    public function firstBytes(string $key, int $length): string
    {
        $result = $this->client()->getObject(['Bucket' => $this->bucket(), 'Key' => $key, 'Range' => 'bytes=0-'.($length - 1)]);

        return self::body($result['Body']);
    }

    /** The whole object, or null when it does not exist (worker only). */
    public function get(string $key): ?string
    {
        try {
            $result = $this->client()->getObject(['Bucket' => $this->bucket(), 'Key' => $key]);
        } catch (S3Exception $e) {
            if ($e->getStatusCode() === 404) {
                return null;
            }
            throw $e;
        }

        return self::body($result['Body']);
    }

    public function put(string $key, string $body, string $type, string $cacheControl): void
    {
        $this->client()->putObject([
            'Bucket' => $this->bucket(),
            'Key' => $key,
            'Body' => $body,
            'ContentType' => $type,
            'CacheControl' => $cacheControl,
        ]);
    }

    /** A server-side copy with the checked type (P2-03: a document kept as uploaded). */
    public function copy(string $from, string $to, string $type): void
    {
        $this->client()->copyObject([
            'Bucket' => $this->bucket(),
            'Key' => $to,
            'CopySource' => $this->bucket().'/'.str_replace('%2F', '/', rawurlencode($from)),
            'ContentType' => $type,
            'MetadataDirective' => 'REPLACE',
        ]);
    }

    public function delete(string $key): void
    {
        $this->client()->deleteObject(['Bucket' => $this->bucket(), 'Key' => $key]);
    }

    /**
     * A presigned GET signed from a fixed start time, so every call in the same window returns the
     * same URL and the browser can cache the image (P6 = A). The response type and disposition are
     * forced (D7).
     */
    public function signedGet(string $key, string $type, string $disposition, int $startTimestamp, int $ttlSeconds): string
    {
        $command = $this->client()->getCommand('GetObject', [
            'Bucket' => $this->bucket(),
            'Key' => $key,
            'ResponseContentType' => $type,
            'ResponseContentDisposition' => $disposition,
        ]);

        return (string) $this->client()
            ->createPresignedRequest($command, $startTimestamp + $ttlSeconds, ['start_time' => $startTimestamp])
            ->getUri();
    }

    private static function body(mixed $body): string
    {
        return $body instanceof StreamInterface || is_string($body) ? (string) $body : '';
    }

    private function disk(): AwsS3V3Adapter
    {
        $disk = $this->filesystems->disk('s3');
        if (! $disk instanceof AwsS3V3Adapter) {
            throw new RuntimeException('The s3 disk is not an S3 adapter.');
        }

        return $disk;
    }
}
