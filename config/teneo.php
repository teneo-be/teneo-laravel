<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Relay login and password
    |--------------------------------------------------------------------------
    |
    | Teneo has no API key. The relay login (mailclass-<name>@tlsrelay.teneo.be)
    | and its password are the credentials, for SMTP and for the API.
    |
    */

    'login' => env('TENEO_RELAY_LOGIN'),

    'password' => env('TENEO_RELAY_PASSWORD'),

    /*
    |--------------------------------------------------------------------------
    | Webhooks
    |--------------------------------------------------------------------------
    |
    | The endpoint is POST /{prefix}/webhook. Set 'enabled' to false to leave
    | the route out. The secret (whsec_...) is shown once in the Teneo console.
    | 'tolerance' is the number of seconds a request timestamp may differ from
    | the clock of your server.
    |
    */

    'webhook' => [
        'enabled' => env('TENEO_WEBHOOK_ENABLED', true),
        'prefix' => env('TENEO_WEBHOOK_PREFIX', 'teneo'),
        'secret' => env('TENEO_WEBHOOK_SECRET'),
        'tolerance' => (int) env('TENEO_WEBHOOK_TOLERANCE', 300),
    ],

];
