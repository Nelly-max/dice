<?php

/*
| The hub (hub.smartmarket.co.ke) handles every M-Pesa call: STK prompts, callbacks,
| Paybill payments and payouts. smartmarket asks it to send / check a prompt and the
| hub asks smartmarket to place an order once its invoice is paid. Both directions are
| signed with HUB_PAY_SECRET (the same value in both .env files, 32+ characters).
*/
return [
    'url' => rtrim((string) env('HUB_PAY_URL', 'https://hub.smartmarket.co.ke'), '/'),
    'secret' => env('HUB_PAY_SECRET'),
];
