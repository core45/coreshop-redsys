<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| RedSys Configuration
|--------------------------------------------------------------------------
|
| The four gateway keys below are the only ones the application reads. They
| are named after the RedSys parameters they feed, not after friendlier
| synonyms — renaming any of them silently breaks the gateway, because the
| call sites below use these exact strings.
|
| Read by:
| - src/RedSysPaymentMethod.php               ds_merchantcode, ds_merchant_terminal, clave_sha256
| - src/Http/Controllers/RedSysController.php path, clave_sha256
| - src/RedSysServiceProvider.php             active, show_on_frontend
|
| Deliberately absent: there is no 'currency' key (the currency comes from
| the order via $order->currency_iso4217_code) and no 'transaction_type'
| key (it is hardcoded to '0' in RedSysPaymentMethod).
|
| Host entries in config/payment-methods.php override 'active' and
| 'show_on_frontend' per key, so disabling this gateway is a single
| `active => false` in the host and does not require touching this file.
|
*/

return [
    'active' => env('REDSYS_ENABLED', false),
    'show_on_frontend' => true,

    'ds_merchantcode' => env('REDSYS_MERCHANT_CODE', ''),

    'ds_merchant_terminal' => env('REDSYS_TERMINAL', '1'),

    'clave_sha256' => env('REDSYS_SECRET_KEY', ''),

    // Test endpoint by default. Production is https://sis.redsys.es/sis/realizarPago
    'path' => env('REDSYS_PATH', 'https://sis-t.redsys.es:25443/sis/realizarPago'),
];
