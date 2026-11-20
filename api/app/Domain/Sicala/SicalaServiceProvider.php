<?php

namespace App\Domain\Sicala;

use App\Domain\Platform\Services\Files;
use App\Domain\Sicala\Console\PricesCommand;
use App\Domain\Sicala\Console\PruneConversationsCommand;
use App\Domain\Sicala\Conversations\ChatFiles;
use App\Domain\Sicala\Provider\AnthropicProvider;
use App\Domain\Sicala\Provider\FakeProvider;
use App\Domain\Sicala\Provider\ModelProvider;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

/**
 * Sícala (P1-06). The provider binding is the one place a real model can be reached:
 * - SICALA_FAKE_SCRIPT set (the e2e API only): the scripted fake from that file;
 * - APP_ENV testing: the scripted fake (tests script it per test);
 * - otherwise: Anthropic through its official SDK.
 */
final class SicalaServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(FakeProvider::class);
        $this->app->singleton(ModelProvider::class, function (): ModelProvider {
            $script = config('prodmee.sicala.fake_script');
            if (is_string($script) && $script !== '') {
                return FakeProvider::fromFile($script);
            }
            if ($this->app->environment('testing')) {
                return $this->app->make(FakeProvider::class);
            }

            return new AnthropicProvider;
        });
    }

    public function boot(): void
    {
        // P2-06 C-S5 (D-C3): chat files in Platform's files. Ready needs nothing; prune keeps a file
        // while a conversation links it.
        $files = $this->app->make(Files::class);
        $files->onReady(ChatFiles::COLLECTION, fn () => null);
        $files->referencedBy(ChatFiles::COLLECTION, fn (array $fileIds): array => ChatFiles::referenced(array_values(array_filter($fileIds, 'is_string'))));

        // Per person (P6 = A): 10 messages a minute and 200 a day; confirm and reject count.
        RateLimiter::for('sicala', function (Request $request): array {
            $user = $request->user()?->getAuthIdentifier();
            $id = is_string($user) ? $user : (string) $request->ip();
            $rate = config('prodmee.sicala.rate');
            $perMinute = is_array($rate) && is_int($rate['per_minute'] ?? null) ? $rate['per_minute'] : 10;
            $perDay = is_array($rate) && is_int($rate['per_day'] ?? null) ? $rate['per_day'] : 200;

            return [Limit::perMinute($perMinute)->by('sicala:m:'.$id), Limit::perDay($perDay)->by('sicala:d:'.$id)];
        });

        if ($this->app->runningInConsole()) {
            $this->commands([PricesCommand::class, PruneConversationsCommand::class]);
        }
    }
}
