<?php

return [
    // Read the existing legacy Paymob credentials; this does not enable or
    // change a payment method, a gateway URL, or settlement behavior.
    'hmac_secret' => env('PAYMOB_HMAC_SECRET'),
    'integrations' => [
        'online' => env('PAYMOB_CARD_INTEGRATION_ID'),
        'v_cash' => env('PAYMOB_MOBILE_WALLET_INTEGRATION_ID'),
    ],
    // A customer who picks Apple Pay on the card checkout is paid through Paymob's Apple Pay integration,
    // not the card one: those receipts are just as valid for an online order (integration numbers are not secret).
    'alternatives' => [
        'online' => [env('PAYMOB_APPLE_PAY_INTEGRATION_ID', '5971490')],
    ],
];
