<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | Account
    |--------------------------------------------------------------------------
    |
    | "account" is the subdomain of the Fakturownia account ("mycompany" for
    | https://mycompany.fakturownia.pl) or a full URL. The API token is in
    | Settings > Account settings > Integration > API authorization code.
    |
    */

    'account' => env('FAKTUROWNIA_ACCOUNT'),

    'api_token' => env('FAKTUROWNIA_API_TOKEN'),

    /*
    |--------------------------------------------------------------------------
    | Defaults
    |--------------------------------------------------------------------------
    |
    | Optional department (seller data) used for new invoices, and whether new
    | invoices are submitted to KSeF on save.
    |
    */

    'department_id' => env('FAKTUROWNIA_DEPARTMENT_ID'),

    'send_to_ksef' => (bool) env('FAKTUROWNIA_SEND_TO_KSEF', false),

    'timeout' => (int) env('FAKTUROWNIA_TIMEOUT', 30),

    /*
    |--------------------------------------------------------------------------
    | Retries and logging
    |--------------------------------------------------------------------------
    |
    | Connection errors, HTTP 429 and 5xx responses of read-only requests
    | (invoices, PDF, KSeF status, XML and UPO, lists) are retried with an
    | exponential delay (attempts is the total number of tries, 1 disables
    | retrying). Creating invoices, sending e-mails, submitting to KSeF and
    | other writes are never repeated, because the API has no idempotency key.
    |
    | Set a log channel to record the method, URL, status and duration of
    | every request. Bodies, headers and credentials are never logged.
    |
    */

    'retry' => [
        'attempts' => (int) env('FAKTUROWNIA_RETRY_ATTEMPTS', 3),
        'sleep' => (int) env('FAKTUROWNIA_RETRY_SLEEP', 200),
    ],

    'log' => [
        'channel' => env('FAKTUROWNIA_LOG_CHANNEL'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Webhooks
    |--------------------------------------------------------------------------
    |
    | Fakturownia calls a URL configured in Settings > API > Webhooks, e.g. on
    | "invoice:create" and "invoice:update" (also fired when KSeF assigns a
    | number). The API does not sign these requests, so the route is protected
    | by a secret token that must be part of the configured URL:
    | https://example.com/fakturownia/webhook?token=YOUR_SECRET
    |
    | With "verify_with_api" the invoice is read again through the API before
    | the InvoiceChanged event fires, so listeners never act on forged data.
    |
    */

    'webhooks' => [
        'enabled' => (bool) env('FAKTUROWNIA_WEBHOOKS_ENABLED', false),
        'secret' => env('FAKTUROWNIA_WEBHOOK_SECRET'),
        'path' => env('FAKTUROWNIA_WEBHOOK_PATH', 'fakturownia/webhook'),
        'name' => 'fakturownia.webhook',
        'middleware' => [],
        'verify_with_api' => (bool) env('FAKTUROWNIA_WEBHOOK_VERIFY_WITH_API', true),
    ],

];
