<?php

declare(strict_types=1);

use Beziworld\Fakturownia\Http\Controllers\WebhookController;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Route;

$middleware = Config::get('fakturownia.webhooks.middleware', []);

Route::match(['GET', 'POST'], (string) Config::get('fakturownia.webhooks.path', 'fakturownia/webhook'), WebhookController::class)
    ->middleware(is_array($middleware) ? $middleware : [])
    ->name((string) Config::get('fakturownia.webhooks.name', 'fakturownia.webhook'));
