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

];
