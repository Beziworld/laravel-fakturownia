<?php

declare(strict_types=1);

namespace Beziworld\Fakturownia;

use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Support\ServiceProvider;

/**
 * Registers the Fakturownia client.
 */
final class FakturowniaServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__ . '/../config/fakturownia.php', 'fakturownia');

        $this->app->singleton(FakturowniaConfig::class, static function (Application $app): FakturowniaConfig {
            /** @var array<string, mixed> $config */
            $config = $app->make(Config::class)->get('fakturownia', []);

            return FakturowniaConfig::fromArray($config);
        });

        $this->app->singleton(FakturowniaClient::class, static fn(Application $app): FakturowniaClient => new FakturowniaClient(
            $app->make(HttpFactory::class),
            $app->make(FakturowniaConfig::class),
        ));
    }

    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->publishes([__DIR__ . '/../config/fakturownia.php' => $this->app->configPath('fakturownia.php')], 'fakturownia-config');
        }
    }
}
