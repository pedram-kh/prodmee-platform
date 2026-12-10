<?php

namespace App\Console\Legacy;

use Aws\S3\S3Client;

/**
 * The private handover bucket of production (LEGACY-02 A2): the colleague uploads the export there
 * (one folder per export), the import downloads it into a temporary folder of the task (removed when
 * the command ends) and writes the files manifest there for the copy. Never the old bucket, never
 * the files bucket. Objects expire by the bucket's lifecycle; the runbook deletes them after use.
 */
final class HandoverBucket
{
    public function __construct(private readonly S3Client $client, public readonly string $bucket) {}

    public function client(): S3Client
    {
        return $this->client;
    }

    /** @return list<string> the keys under $prefix (not recursive into deeper folders) */
    public function keys(string $prefix): array
    {
        $keys = [];
        $token = null;
        do {
            $args = ['Bucket' => $this->bucket, 'Prefix' => $prefix, 'Delimiter' => '/'] + ($token === null ? [] : ['ContinuationToken' => $token]);
            $result = $this->client->listObjectsV2($args);
            foreach ((array) ($result['Contents'] ?? []) as $object) {
                if (is_array($object) && is_string($object['Key'] ?? null)) {
                    $keys[] = $object['Key'];
                }
            }
            $next = $result['NextContinuationToken'] ?? null;
            $token = ($result['IsTruncated'] ?? false) === true && is_string($next) ? $next : null;
        } while ($token !== null);

        return $keys;
    }

    public function download(string $key, string $path): void
    {
        $this->client->getObject(['Bucket' => $this->bucket, 'Key' => $key, 'SaveAs' => $path]);
    }

    public function put(string $key, string $path): void
    {
        $this->client->putObject(['Bucket' => $this->bucket, 'Key' => $key, 'SourceFile' => $path, 'ContentType' => 'application/json', 'ServerSideEncryption' => 'AES256']);
    }

    /**
     * Download one export (the JSON files directly under $prefix) into a new private temporary
     * folder of this machine and return it. The names are checked first (LegacyExport::checkNames):
     * a table with secrets or an unknown file refuses before any byte is downloaded, and the tables
     * the import ignores are not downloaded. The caller removes the folder (removeFolder).
     *
     * @throws LegacyRefused
     */
    public function fetchExport(string $prefix): string
    {
        $prefix = $prefix === '' || str_ends_with($prefix, '/') ? $prefix : $prefix.'/';
        $names = [];
        foreach ($this->keys($prefix) as $key) {
            $name = substr($key, strlen($prefix));
            if ($name !== '' && str_ends_with($name, '.json')) {
                $names[$name] = $key;
            }
        }
        if ($names === []) {
            throw new LegacyRefused('No export under s3://'.$this->bucket.'/'.$prefix.'.');
        }
        $known = LegacyExport::checkNames(array_keys($names));
        $dir = sys_get_temp_dir().'/prodmee-export-'.bin2hex(random_bytes(8));
        if (! mkdir($dir, 0700)) {
            throw new LegacyRefused('No temporary folder for the export.');
        }
        try {
            foreach ($known as $name => [$table]) {
                if (in_array($table, LegacyExport::IMPORTED, true)) {
                    $this->download($names[$name], $dir.'/'.$name);
                    chmod($dir.'/'.$name, 0600);
                }
            }
        } catch (\Throwable $e) {
            self::removeFolder($dir);
            throw $e;
        }

        return $dir;
    }

    /** Remove a folder made by fetchExport (its files first). */
    public static function removeFolder(string $dir): void
    {
        foreach (glob($dir.'/*') ?: [] as $file) {
            @unlink($file);
        }
        @rmdir($dir);
    }
}
