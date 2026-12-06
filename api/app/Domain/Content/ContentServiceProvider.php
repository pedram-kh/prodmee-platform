<?php

namespace App\Domain\Content;

use App\Domain\Content\Actions\ManageStoryDocuments;
use App\Domain\Content\Console\CreateWriterCommand;
use App\Domain\Content\Models\StoryDocument;
use App\Domain\Platform\Services\Files;
use Illuminate\Support\ServiceProvider;

/**
 * The content marketplace (P4): writers, stories and their materials; the producer's Discover.
 * Registers what Files needs for the `story_document` collection and the `writer:create` command.
 */
final class ContentServiceProvider extends ServiceProvider
{
    public function boot(Files $files): void
    {
        // A material joins its story on confirm; nothing to do when the worker is done.
        $files->onReady(ManageStoryDocuments::FILES, fn () => null);
        $files->onRejected(ManageStoryDocuments::FILES, ManageStoryDocuments::rejected(...));
        // files:prune never removes a file a story still lists.
        $files->referencedBy(ManageStoryDocuments::FILES, function (array $fileIds): array {
            /** @var list<string> */
            return StoryDocument::query()->whereIn('file_id', $fileIds)->pluck('file_id')->all();
        });

        if ($this->app->runningInConsole()) {
            $this->commands([CreateWriterCommand::class]);
        }
    }
}
