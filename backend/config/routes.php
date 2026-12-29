<?php

declare(strict_types=1);

use yii\rest\UrlRule;

/*
 * The API's URL rules. Every route lives under /api, the prefix nginx and the Angular dev
 * server send to PHP, so nothing rewrites paths. Parsing is strict: a URL no rule matches is a 404.
 */

return [
    'GET,HEAD api/health-check' => 'site/health-check',

    'POST api/auth/<action:(register|confirm-email|resend-confirmation|login|guest|refresh|logout|forgot-password|reset-password|change-password)>' => 'v1/auth/<action>',

    'GET,HEAD api/dashboard' => 'v1/dashboard/view',
    'GET,HEAD api/users/me' => 'v1/me/view',
    'PATCH api/users/me' => 'v1/me/update',
    // GET/POST /api/users, GET/PUT/PATCH/DELETE /api/users/{id}, OPTIONS on both.
    ['class' => UrlRule::class, 'prefix' => 'api', 'pluralize' => false, 'controller' => ['users' => 'v1/users']],
    // GET/POST /api/categories, /api/products and /api/customers, GET/PUT/PATCH/DELETE /api/{...}/{id} (DELETE soft-deletes), and restore.
    'POST api/<controller:(categories|products|customers)>/<id:\d+>/restore' => 'v1/<controller>/restore',
    ['class' => UrlRule::class, 'prefix' => 'api', 'pluralize' => false, 'controller' => [
        'categories' => 'v1/categories',
        'products' => 'v1/products',
        'customers' => 'v1/customers',
    ]],

    // The stock ledger: GET /api/stock-movements, GET /api/stock-movements/{id}; POST adds a receipt or an adjustment.
    'POST api/stock-movements/receipts' => 'v1/stock-movements/receive',
    'POST api/stock-movements/adjustments' => 'v1/stock-movements/adjust',
    ['class' => UrlRule::class, 'prefix' => 'api', 'pluralize' => false, 'only' => ['index', 'view', 'options'], 'controller' => ['stock-movements' => 'v1/stock-movements']],

    // Orders: GET/POST /api/orders, GET/PATCH /api/orders/{id}, and the transitions.
    'POST api/orders/<id:\d+>/<action:(confirm|ship|cancel)>' => 'v1/orders/<action>',
    ['class' => UrlRule::class, 'prefix' => 'api', 'pluralize' => false, 'except' => ['delete'], 'controller' => ['orders' => 'v1/orders']],
];
