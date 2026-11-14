<?php

namespace App\Domain\Sicala;

use App\Domain\Sicala\Console\PricesCommand;
use App\Domain\Sicala\Provider\AnthropicProvider;
use App\Domain\Sicala\Provider\FakeProvider;
use App\Domain\Sicala\Provider\ModelProvider;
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
        $this->app->singleton(ModelProvider::class, function (): ModelProvider {
            $script = config('prodmee.sicala.fake_script');
            if (is_string($script) && $script !== '') {
                return FakeProvider::fromFile($script);
            }
            if ($this->app->environment('testing')) {
                return new FakeProvider;
            }

            return new AnthropicProvider;
        });
    }

    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->commands([PricesCommand::class]);
        }
    }
}
