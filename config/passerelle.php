<?php

return [

    // Your Passerelle server. The default is the local simulator: npx @nativia/passerelle dev
    'url' => env('PASSERELLE_URL', 'http://localhost:8787'),

    // Its secret key. The simulator's is sk_test_passerelle.
    'key' => env('PASSERELLE_API_KEY'),

    // Signs the webhooks. The simulator's is whsec_test_passerelle. While you replace one secret with
    // another, give both in an array.
    'webhook_secret' => env('PASSERELLE_WEBHOOK_SECRET'),

    // Where Passerelle sends its webhooks on this app. Null to write your own route.
    'webhook_path' => 'passerelle/webhook',

    // Seconds to wait for an answer.
    'timeout' => 30,

];
