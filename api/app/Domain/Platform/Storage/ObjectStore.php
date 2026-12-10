<?php

namespace App\Domain\Platform\Storage;

use App\Domain\Platform\Documents\FileSource;
use Aws\S3\Exception\S3Exception;
use Aws\S3\PostObjectV4;
use Aws\S3\S3Client;
use Closure;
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

    /**
     * Stream an object to a file on this machine (LEGACY-01 Q6, worker only): its bytes never pass
     * through PHP's memory. False when the object does not exist.
     */
    public function download(string $key, string $path): bool
    {
        try {
            $this->client()->getObject(['Bucket' => $this->bucket(), 'Key' => $key, 'SaveAs' => $path]);
        } catch (S3Exception $e) {
            if ($e->getStatusCode() === 404) {
                return false;
            }
            throw $e;
        }

        return true;
    }

    /**
     * Run $use with the object streamed to a temporary file (null when the object does not exist);
     * the file is removed afterwards, also when $use throws (LEGACY-01 Q6).
     *
     * @template TReturn
     *
     * @param  Closure(FileSource|null): TReturn  $use
     * @return TReturn
     */
    public function withLocalCopy(string $key, Closure $use): mixed
    {
        $path = tempnam(sys_get_temp_dir(), 'prodmee-file-');
        if ($path === false) {
            throw new RuntimeException('no temporary file');
        }
        try {
            return $use($this->download($key, $path) ? new FileSource($path) : null);
        } finally {
            @unlink($path);
        }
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

    /**
     * LEGACY-02 A1: a server-side copy from ANOTHER bucket (the old platform's) into this bucket.
     * The call is made on this bucket (the destination); the other bucket is only its source.
     */
    public function copyFromBucket(string $bucket, string $from, string $to, string $type): void
    {
        $this->client()->copyObject([
            'Bucket' => $this->bucket(),
            'Key' => $to,
            'CopySource' => $bucket.'/'.str_replace('%2F', '/', rawurlencode($from)),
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

    /*
    | Multipart uploads (P2-05, D-B6): a video of up to 5 GB goes up in parts, each with its own
    | presigned PUT; the browser keeps each part's ETag; the API completes the upload. Parts not
    | completed are aborted by files:prune after a day (TD-027).
    */

    /** Start a multipart upload of exactly this key and type; its upload id. */
    public function createMultipart(string $key, string $type): string
    {
        $result = $this->client()->createMultipartUpload(['Bucket' => $this->bucket(), 'Key' => $key, 'ContentType' => $type]);
        $id = $result['UploadId'];
        assert(is_string($id) && $id !== '');

        return $id;
    }

    /** A presigned PUT for one part (1–10,000) of a multipart upload, valid $ttlSeconds. */
    public function partUrl(string $key, string $uploadId, int $partNumber, int $ttlSeconds): string
    {
        $command = $this->client()->getCommand('UploadPart', [
            'Bucket' => $this->bucket(), 'Key' => $key, 'UploadId' => $uploadId, 'PartNumber' => $partNumber,
        ]);

        return (string) $this->client()->createPresignedRequest($command, '+'.$ttlSeconds.' seconds')->getUri();
    }

    /**
     * The parts storage has received (to resume), in order.
     *
     * @return list<array{partNumber: int, etag: string, size: int}>
     */
    public function listParts(string $key, string $uploadId): array
    {
        $parts = [];
        $marker = 0;
        do {
            $result = $this->client()->listParts(['Bucket' => $this->bucket(), 'Key' => $key, 'UploadId' => $uploadId, 'PartNumberMarker' => $marker]);
            $page = $result['Parts'] ?? [];
            foreach (is_array($page) ? $page : [] as $part) {
                if (is_array($part) && is_numeric($part['PartNumber'] ?? null) && is_string($part['ETag'] ?? null)) {
                    $parts[] = ['partNumber' => (int) $part['PartNumber'], 'etag' => $part['ETag'], 'size' => is_numeric($part['Size'] ?? null) ? (int) $part['Size'] : 0];
                }
            }
            $next = $result['NextPartNumberMarker'] ?? null;
            $truncated = ($result['IsTruncated'] ?? false) === true && is_numeric($next);
            $marker = is_numeric($next) ? (int) $next : 0;
        } while ($truncated);

        return $parts;
    }

    /** @param  list<array{partNumber: int, etag: string}>  $parts */
    public function completeMultipart(string $key, string $uploadId, array $parts): void
    {
        $this->client()->completeMultipartUpload([
            'Bucket' => $this->bucket(), 'Key' => $key, 'UploadId' => $uploadId,
            'MultipartUpload' => ['Parts' => array_map(fn (array $p) => ['PartNumber' => $p['partNumber'], 'ETag' => $p['etag']], $parts)],
        ]);
    }

    public function abortMultipart(string $key, string $uploadId): void
    {
        $this->client()->abortMultipartUpload(['Bucket' => $this->bucket(), 'Key' => $key, 'UploadId' => $uploadId]);
    }

    /**
     * Multipart uploads under a prefix started before $before (files:prune).
     *
     * @return list<array{key: string, uploadId: string, initiated: int}>
     */
    public function multipartUploads(string $prefix, int $before): array
    {
        $uploads = [];
        $keyMarker = null;
        $idMarker = null;
        do {
            $result = $keyMarker === null
                ? $this->client()->listMultipartUploads(['Bucket' => $this->bucket(), 'Prefix' => $prefix])
                : $this->client()->listMultipartUploads(['Bucket' => $this->bucket(), 'Prefix' => $prefix, 'KeyMarker' => $keyMarker, 'UploadIdMarker' => is_string($idMarker) ? $idMarker : '']);
            $page = $result['Uploads'] ?? [];
            foreach (is_array($page) ? $page : [] as $u) {
                $initiated = is_array($u) ? ($u['Initiated'] ?? null) : null;
                $time = $initiated instanceof \DateTimeInterface ? $initiated->getTimestamp() : (is_string($initiated) ? (int) strtotime($initiated) : 0);
                if (is_array($u) && is_string($u['Key'] ?? null) && is_string($u['UploadId'] ?? null) && $time < $before) {
                    $uploads[] = ['key' => $u['Key'], 'uploadId' => $u['UploadId'], 'initiated' => $time];
                }
            }
            $truncated = ($result['IsTruncated'] ?? false) === true;
            $keyMarker = $result['NextKeyMarker'] ?? null;
            $idMarker = $result['NextUploadIdMarker'] ?? null;
        } while ($truncated && is_string($keyMarker));

        return $uploads;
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
