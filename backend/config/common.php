<?php

declare(strict_types=1);

/*
 * Configuration shared by the API and the console. Every setting that differs between
 * environments comes from an environment variable, read with env() (GlobalFunctions.php), which
 * fails when one isn't set; there are no *-local.php files to copy.
 */

use app\core\components\RequestId;
use app\core\db\ActiveRecord;
use app\core\log\FileTarget;
use app\domain\inventory\services\StockService;
use app\domain\inventory\services\StockServiceInterface;
use app\domain\orders\services\OrderService;
use app\domain\orders\services\OrderServiceInterface;
use app\domain\users\services\UserService;
use app\domain\users\services\UserServiceInterface;
use app\domain\workspaces\components\CurrentWorkspace;
use app\domain\workspaces\services\DemoData;
use app\domain\workspaces\services\DemoDataInterface;
use app\domain\workspaces\services\GuestService;
use app\domain\workspaces\services\GuestServiceInterface;
use yii\db\ActiveQuery;
use yii\db\Connection;
use yii\gii\generators\model\Generator as ModelGenerator;
use yii\gii\Module as GiiModule;
use yii\i18n\PhpMessageSource;
use yii\rbac\DbManager;
use yii\rbac\ManagerInterface;
use yii\symfonymailer\Mailer;

// Read when the configuration loads, not when a factory below first runs, so a missing one stops
// the app at startup (ADR 003).
$appName = env('APP_NAME');
$appUrl = env('APP_URL');
$mailerFrom = env('MAILER_FROM');

// What Yii's ErrorHandler logs for a client's mistake (a 4xx, a stale version's 409): expected
// answers, already one line each in the request log, so kept out of the error and warning files.
$clientErrors = ['yii\\web\\HttpException:4*', 'yii\\db\\StaleObjectException'];

$config = [
    'name' => $appName,
    'language' => 'en-US',
    'sourceLanguage' => 'en-US',
    'timeZone' => 'UTC',
    'bootstrap' => ['log', 'mailer'],
    'aliases' => [
        '@bower' => '@vendor/bower-asset',
        '@npm' => '@vendor/npm-asset',
    ],
    'container' => [
        'definitions' => [
            ManagerInterface::class => static fn(): ManagerInterface => Yii::$app->authManager,
        ],
        // Services: one instance per application, built by a factory that hands the constructor
        // its components and settings (ADR 006). A factory, not autowiring: Yii builds the jwt and
        // security components through the container, so mapping their classes to them recurses.
        'singletons' => [
            // jwt is a web component (web.php): the console can't build this one.
            UserServiceInterface::class => static fn(): UserServiceInterface => new UserService(
                jwt: Yii::$app->jwt,
                mailer: Yii::$app->mailer,
                security: Yii::$app->security,
                authManager: Yii::$app->authManager,
                appUrl: $appUrl,
                senderEmail: $mailerFrom,
                senderName: $appName,
            ),
            StockServiceInterface::class => static fn(): StockServiceInterface => new StockService(db: Yii::$app->db),
            OrderServiceInterface::class => static fn(): OrderServiceInterface => new OrderService(
                db: Yii::$app->db,
                stock: Yii::$container->get(StockServiceInterface::class),
            ),
            DemoDataInterface::class => static fn(): DemoDataInterface => new DemoData(
                db: Yii::$app->db,
                stock: Yii::$container->get(StockServiceInterface::class),
                orders: Yii::$container->get(OrderServiceInterface::class),
            ),
            GuestServiceInterface::class => static fn(): GuestServiceInterface => new GuestService(
                db: Yii::$app->db,
                demoData: Yii::$container->get(DemoDataInterface::class),
                authManager: Yii::$app->authManager,
                security: Yii::$app->security,
            ),
        ],
    ],
    'components' => [
        'requestId' => [
            'class' => RequestId::class,
        ],
        // The workspace queries are limited to (ADR 017): the signed-in user's (web.php), or the
        // one a command sets.
        'workspace' => [
            'class' => CurrentWorkspace::class,
        ],
        'authManager' => [
            'class' => DbManager::class,
            'cache' => 'cache',
        ],
        'mailer' => [
            'class' => Mailer::class,
            'viewPath' => '@app/mail',
            'transport' => ['dsn' => env('MAILER_DSN')],
        ],
        'db' => [
            'class' => Connection::class,
            'dsn' => env('DB_DSN'),
            'username' => env('DB_USER'),
            'password' => env('DB_PASSWORD'),
            'enableSchemaCache' => YII_ENV_PROD,
        ],
        'i18n' => [
            'translations' => [
                // app: texts the API returns; app/error: error messages. English is the source.
                'app*' => [
                    'class' => PhpMessageSource::class,
                    'basePath' => '@app/core/messages',
                    'sourceLanguage' => 'en-US',
                    'fileMap' => [
                        'app' => 'app.php',
                        'app/error' => 'error.php',
                    ],
                ],
            ],
        ],
        // One file a day per kind (runtime/logs/<kind>/<yyyymmdd>_app.log; a volume in production).
        'log' => [
            'traceLevel' => YII_DEBUG ? 3 : 0,
            'targets' => [
                'errorFile' => [
                    'class' => FileTarget::class,
                    'levels' => ['error'],
                    // Only the query string: bodies hold passwords and tokens (ADR 015).
                    'logVars' => ['_GET'],
                    'except' => $clientErrors,
                    'logFile' => '@runtime/logs/error/app.log',
                    'enableDatePrefix' => true,
                ],
                'warningFile' => [
                    'class' => FileTarget::class,
                    'levels' => ['warning'],
                    // Only the query string: bodies hold passwords and tokens (ADR 015).
                    'logVars' => ['_GET'],
                    'except' => $clientErrors,
                    'logFile' => '@runtime/logs/warning/app.log',
                    'enableDatePrefix' => true,
                ],
                'requestFile' => [
                    'class' => FileTarget::class,
                    'levels' => ['info'],
                    'categories' => ['request'],
                    'logVars' => [],
                    'maxFileSize' => 1024,
                    'logFile' => '@runtime/logs/request/app.log',
                    'enableDatePrefix' => true,
                ],
                // Business events (guests created and pruned, access refused), one line each:
                // Yii::info([...], 'business').
                'businessFile' => [
                    'class' => FileTarget::class,
                    'levels' => ['info'],
                    'categories' => ['business'],
                    'logVars' => [],
                    'maxFileSize' => 1024,
                    'logFile' => '@runtime/logs/business/app.log',
                    'enableDatePrefix' => true,
                ],
                // Warnings logged under the `debug` category: Yii::warning($message, 'debug').
                'debugFile' => [
                    'class' => FileTarget::class,
                    'levels' => ['warning'],
                    'categories' => ['debug'],
                    'logVars' => [],
                    'maxFileSize' => 1024,
                    'logFile' => '@runtime/logs/debug/app.log',
                    'enableDatePrefix' => true,
                ],
            ],
        ],
    ],
    'params' => require __DIR__ . '/params.php',
];

if (YII_ENV_DEV) {
    // Gii, for the console (./yii gii/model --tableName=project --modelClass=Project, with the namespaces below)
    // and the web form (http://localhost:8080/gii). Its models extend the core base classes.
    // Any address may open the form: development ports bind to 127.0.0.1 only (compose.yaml).
    $config['bootstrap'][] = 'gii';
    $config['modules']['gii'] = [
        'class' => GiiModule::class,
        'allowedIPs' => ['*'],
        'generators' => [
            'model' => [
                'class' => ModelGenerator::class,
                // Pass the feature's namespaces: --ns='app\domain\<feature>\models'
                // --queryNs='app\domain\<feature>\queries' (ADR 005).
                'ns' => 'app\\domain',
                'baseClass' => ActiveRecord::class,
                'queryNs' => 'app\\domain',
                'queryBaseClass' => ActiveQuery::class,
                'singularize' => true,
                'useClassConstant' => true,
                // tools/gii/model: final, typed, optimisticLock() and fields() with DateHelper.
                'templates' => ['app' => '@app/tools/gii/model'],
                'template' => 'app',
            ],
        ],
    ];
}

return $config;
