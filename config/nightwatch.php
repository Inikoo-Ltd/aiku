<?php

return [
    'enabled' => env('NIGHTWATCH_ENABLED', true) && env('NIGHTOWL_TOKEN') !== null,

    /*
     * X-Notes-Proof lets its holder overwrite or delete the hidden notes of My notes (INI-788), so telemetry never keeps it.
     */
    'redact_headers' => [...explode(',', env('NIGHTWATCH_REDACT_HEADERS', 'Authorization,Cookie,Proxy-Authorization,X-CSRF-TOKEN,X-XSRF-TOKEN')), 'X-Notes-Proof'],
];
