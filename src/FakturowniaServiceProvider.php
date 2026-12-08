<?php

declare(strict_types=1);

namespace Beziworld\Fakturownia;

use Beziworld\Fakturownia\Console\PingCommand;
use Composer\InstalledVersions;
use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Foundation\Console\AboutCommand;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Support\ServiceProvider;
use Psr\Log\LoggerInterface;

/**
 * Registers the Fakturownia client, the optional webhook route, the console
 * command and the "about" section.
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

        $this->app->singleton(FakturowniaClient::class, static function (Application $app): FakturowniaClient {
            $config = $app->make(FakturowniaConfig::class);

            $logger = $config->logChannel === null ? null : $app->make('log')->channel($config->logChannel);

            return new FakturowniaClient(
                $app->make(HttpFactory::class),
                $config,
                $logger instanceof LoggerInterface ? $logger : null,
            );
        });
    }

    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->publishes([__DIR__ . '/../config/fakturownia.php' => $this->app->configPath('fakturownia.php')], 'fakturownia-config');
            $this->commands([PingCommand::class]);
            $this->registerAboutSection();
        }

        if ((bool) $this->app->make(Config::class)->get('fakturownia.webhooks.enabled', false)) {
            $this->loadRoutesFrom(__DIR__ . '/../routes/fakturownia.php');
        }
    }

    /**
     * Adds a "Fakturownia" section to "php artisan about" without revealing any credential.
     */
    private function registerAboutSection(): void
    {
        if (! class_exists(AboutCommand::class)) {
            return;
        }

        AboutCommand::add('Fakturownia', function (): array {
            $config = $this->app->make(Config::class);
            $configured = static fn(string $key): bool => is_string($value = $config->get($key)) && trim($value) !== '';

            return [
                'Version' => InstalledVersions::isInstalled('beziworld/laravel-fakturownia')
                    ? (string) InstalledVersions::getPrettyVersion('beziworld/laravel-fakturownia')
                    : 'unknown',
                'Account' => $configured('fakturownia.account') ? (string) $config->get('fakturownia.account') : '<fg=yellow;options=bold>MISSING</>',
                'Credentials' => $configured('fakturownia.api_token')
                    ? '<fg=green;options=bold>CONFIGURED</>'
                    : '<fg=yellow;options=bold>MISSING</>',
                'KSeF on save' => (bool) $config->get('fakturownia.send_to_ksef', false) ? 'enabled' : 'disabled',
                'Webhooks' => (bool) $config->get('fakturownia.webhooks.enabled', false)
                    ? '/' . ltrim((string) $config->get('fakturownia.webhooks.path', 'fakturownia/webhook'), '/')
                    : 'disabled',
                'Log channel' => is_string($channel = $config->get('fakturownia.log.channel')) && $channel !== '' ? $channel : 'none',
            ];
        });
    }
}
