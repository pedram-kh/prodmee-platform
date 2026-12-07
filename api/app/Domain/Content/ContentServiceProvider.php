<?php

namespace App\Domain\Content;

use App\Domain\Content\Actions\ManageStoryDocuments;
use App\Domain\Content\Console\CreateWriterCommand;
use App\Domain\Content\Models\StoryDocument;
use App\Domain\Content\Sicala\Tools\MakeOfferTool;
use App\Domain\Content\Sicala\Tools\MyOffersTool;
use App\Domain\Content\Sicala\Tools\MyStoriesTool;
use App\Domain\Content\Sicala\Tools\OpenContentTool;
use App\Domain\Content\Sicala\Tools\OpenStoryTool;
use App\Domain\Content\Sicala\Tools\ProposeStoryEditTool;
use App\Domain\Content\Sicala\Tools\ProposeVisibilityTool;
use App\Domain\Content\Sicala\Tools\RequestAccessTool;
use App\Domain\Content\Sicala\Tools\SearchStoriesTool;
use App\Domain\Platform\Services\Files;
use Illuminate\Support\ServiceProvider;

/**
 * The content marketplace (P4): writers, stories and their materials; the producer's Discover.
 * Registers what Files needs for the `story_document` collection and the `writer:create` command.
 */
final class ContentServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // P4 run 3 (P12, Q6): Sícala's content tools. The writer's only in the Content door; the
        // producer's only in the company door, for internal people.
        $this->app->tag([
            MyStoriesTool::class, MyOffersTool::class, ProposeStoryEditTool::class, ProposeVisibilityTool::class, OpenContentTool::class,
            SearchStoriesTool::class, OpenStoryTool::class, RequestAccessTool::class, MakeOfferTool::class,
        ], 'sicala.tools');
    }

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
