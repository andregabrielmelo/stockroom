<?php

declare(strict_types=1);

use yii\rest\UrlRule;

/*
 * The API's URL rules. Every route lives under /api, the prefix nginx and the Angular dev
 * server send to PHP, so nothing rewrites paths; the endpoints under /api/v1, the version of
 * their contract (ADR 024), and the health check, a probe for the infrastructure, outside it.
 * Parsing is strict: a URL no rule matches is a 404.
 */

return [
    'GET,HEAD api/health-check' => 'site/health-check',

    'POST api/v1/auth/<action:(register|confirm-email|resend-confirmation|login|guest|refresh|logout|forgot-password|reset-password|change-password)>' => 'v1/auth/<action>',

    'GET,HEAD api/v1/dashboard' => 'v1/dashboard/view',
    'GET,HEAD api/v1/users/me' => 'v1/me/view',
    'PATCH api/v1/users/me' => 'v1/me/update',
    // GET/POST /api/v1/users, GET/PUT/PATCH/DELETE /api/v1/users/{id}, OPTIONS on both.
    ['class' => UrlRule::class, 'prefix' => 'api/v1', 'pluralize' => false, 'controller' => ['users' => 'v1/users']],
    // GET/POST /api/v1/categories, /api/v1/products and /api/v1/customers, GET/PUT/PATCH/DELETE
    // /api/v1/{...}/{id} (DELETE soft-deletes), and POST /api/v1/{...}/{id}/restore (ADR 027).
    'POST api/v1/<controller:(categories|products|customers)>/<id:\d+>/restore' => 'v1/<controller>/restore',
    ['class' => UrlRule::class, 'prefix' => 'api/v1', 'pluralize' => false, 'controller' => [
        'categories' => 'v1/categories',
        'products' => 'v1/products',
        'customers' => 'v1/customers',
    ]],

    // The stock ledger: GET /api/v1/stock-movements, GET /api/v1/stock-movements/{id}; POST adds a receipt or an adjustment.
    'POST api/v1/stock-movements/receipts' => 'v1/stock-movements/receive',
    'POST api/v1/stock-movements/adjustments' => 'v1/stock-movements/adjust',
    ['class' => UrlRule::class, 'prefix' => 'api/v1', 'pluralize' => false, 'only' => ['index', 'view', 'options'], 'controller' => ['stock-movements' => 'v1/stock-movements']],

    // Orders: GET/POST /api/v1/orders, GET/PATCH /api/v1/orders/{id}, the transitions, and a draft's
    // lines: POST /api/v1/orders/{id}/lines, PATCH/DELETE /api/v1/orders/{id}/lines/{lineId}.
    'POST api/v1/orders/<orderId:\d+>/lines' => 'v1/order-lines/create',
    'PATCH api/v1/orders/<orderId:\d+>/lines/<id:\d+>' => 'v1/order-lines/update',
    'DELETE api/v1/orders/<orderId:\d+>/lines/<id:\d+>' => 'v1/order-lines/delete',
    'POST api/v1/orders/<id:\d+>/<action:(confirm|ship|cancel)>' => 'v1/orders/<action>',
    ['class' => UrlRule::class, 'prefix' => 'api/v1', 'pluralize' => false, 'except' => ['delete'], 'controller' => ['orders' => 'v1/orders']],
];
