<?php

/*
 * Entrada com digital/rosto (WebAuthn). A passkey fica presa ao domínio do
 * front-end: trocar o domínio exige que cada pessoa ative de novo.
 */
$frontend = rtrim((string) env('FRONTEND_URL', env('APP_URL', 'http://localhost')), '/');

return [

    'relying_party_id' => env('PASSKEYS_RELYING_PARTY_ID') ?: (parse_url($frontend, PHP_URL_HOST) ?: 'localhost'),

    'allowed_origins' => [$frontend],

    'user_handle_secret' => env('PASSKEYS_USER_HANDLE_SECRET', env('APP_KEY', '')),

    'timeout' => 60000,

    'guard' => 'web',

];
