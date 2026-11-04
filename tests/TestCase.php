<?php

declare(strict_types=1);

namespace Beziworld\Fakturownia\Tests;

use Beziworld\Fakturownia\FakturowniaServiceProvider;
use Orchestra\Testbench\TestCase as Orchestra;

abstract class TestCase extends Orchestra
{
    protected function getPackageProviders($app): array
    {
        return [FakturowniaServiceProvider::class];
    }

    protected function defineEnvironment($app): void
    {
        $app['config']->set('fakturownia.account', 'acme');
        $app['config']->set('fakturownia.api_token', 'token-123');
    }
}
