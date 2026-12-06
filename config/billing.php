<?php

use App\Services\Domains\ManualRegistrar;
use App\Services\Domains\ResellerClubRegistrar;
use App\Services\Payments\ManualGateway;
use App\Services\Payments\PayPalGateway;
use App\Services\Payments\SslCommerzGateway;

return [

    /*
    | The host name this system signs dPanel requests with. It must be in
    | WHMCS_ALLOWED_DOMAINS on every dPanel server.
    */
    'hostname' => env('BILLING_HOSTNAME') ?: parse_url((string) env('APP_URL', 'http://localhost'), PHP_URL_HOST),

    /*
    | Staff must turn on two-factor authentication before they can open the
    | admin area. Only meant to be off while developing.
    */
    'require_staff_2fa' => (bool) env('BILLING_REQUIRE_STAFF_2FA', env('APP_ENV', 'production') !== 'local'),

    'monitoring' => [
        // A new state must be seen this many checks in a row before it counts.
        'confirm_checks' => 2,
        'disk_percent' => 90,
        'memory_percent' => 95,
        'certificate_days' => 7,
        'keep_days' => 30,
    ],

    'proxmox' => [
        // A terminated virtual server is stopped, and deleted this many days later.
        'keep_days' => (int) env('BILLING_VPS_KEEP_DAYS', 7),
    ],

    /*
    | Every way to pay. An administrator turns them on and fills in the
    | credentials under Payment settings; nothing is for sale through them before.
    */
    'gateways' => [
        ManualGateway::class,
        SslCommerzGateway::class,
        PayPalGateway::class,
    ],

    /*
    | Every place where domains can be registered. Each domain ending has one
    | of them, so they can be used next to each other.
    */
    'registrars' => [
        ManualRegistrar::class,
        ResellerClubRegistrar::class,
    ],

];
