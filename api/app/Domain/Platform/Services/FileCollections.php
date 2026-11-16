<?php

namespace App\Domain\Platform\Services;

use Closure;
use InvalidArgumentException;

/**
 * The registry of collections (P1-04, D6). The rules come from config/prodmee/files.php; the
 * owning domain registers, through Files, what happens when a file becomes ready and how to tell
 * whether a file is still referenced (prune never removes a referenced file, C2).
 */
final class FileCollections
{
    /** @var array<string, Closure(string, string, string|null, array<string, string>): void> collection => fn(fileId, ownerId, uploadedBy, context) */
    private array $readyHandlers = [];

    /** @var array<string, Closure(list<string>): list<string>> collection => fn(fileIds): referenced ids */
    private array $referenceChecks = [];

    /** @var array<string, Closure(string): void> collection => fn(fileId), called when an upload is rejected (P2-03) */
    private array $rejectedHandlers = [];

    public function get(string $name): FileCollection
    {
        $config = config('prodmee.files.collections.'.$name);
        if (! is_array($config)) {
            throw new InvalidArgumentException("Unknown file collection [$name].");
        }

        /** @var array{owner: 'user'|'company', types: list<string>, max_bytes: int, max_pixels: int, max_side: int, variants: array<string, array{0: int, 1: 'cover'|'fit', 2?: int}>, kind?: 'image'|'document', type_max_bytes?: array<string, int>} $config */
        return new FileCollection(
            $name,
            $config['owner'],
            $config['types'],
            $config['max_bytes'],
            $config['max_pixels'],
            $config['max_side'],
            $config['variants'],
            $config['kind'] ?? 'image',
            $config['type_max_bytes'] ?? [],
        );
    }

    /** @return list<string> */
    public function names(string $owner): array
    {
        $all = config('prodmee.files.collections');
        assert(is_array($all));
        $names = [];
        foreach ($all as $name => $config) {
            if (is_array($config) && ($config['owner'] ?? null) === $owner) {
                $names[] = (string) $name;
            }
        }

        return $names;
    }

    /** @param  Closure(string, string, string|null, array<string, string>): void  $handler */
    public function onReady(string $collection, Closure $handler): void
    {
        $this->readyHandlers[$collection] = $handler;
    }

    /** @param  Closure(list<string>): list<string>  $check */
    public function referencedBy(string $collection, Closure $check): void
    {
        $this->referenceChecks[$collection] = $check;
    }

    /** @param  Closure(string): void  $handler */
    public function onRejected(string $collection, Closure $handler): void
    {
        $this->rejectedHandlers[$collection] = $handler;
    }

    /** Tells the owning domain an upload was refused (no handler: nothing to do). */
    public function rejected(string $collection, string $fileId): void
    {
        if (isset($this->rejectedHandlers[$collection])) {
            ($this->rejectedHandlers[$collection])($fileId);
        }
    }

    /** @param  array<string, string>  $context  what the owning domain gave the upload (P2-03: a cover's project) */
    public function ready(string $collection, string $fileId, string $ownerId, ?string $uploadedBy = null, array $context = []): void
    {
        ($this->readyHandlers[$collection] ?? throw new InvalidArgumentException("No ready handler for [$collection]."))($fileId, $ownerId, $uploadedBy, $context);
    }

    /**
     * Which of these files are still referenced. Without a registered check every file counts as
     * referenced, so prune removes nothing it cannot prove unused.
     *
     * @param  list<string>  $fileIds
     * @return list<string>
     */
    public function referenced(string $collection, array $fileIds): array
    {
        $check = $this->referenceChecks[$collection] ?? null;

        return $check === null ? $fileIds : $check($fileIds);
    }
}
