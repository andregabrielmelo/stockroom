<?php

declare(strict_types=1);

namespace app\modules\v1;

use app\modules\v1\auth\controllers\AuthController;
use app\modules\v1\catalog\controllers\CategoriesController;
use app\modules\v1\catalog\controllers\ProductsController;
use app\modules\v1\dashboard\controllers\DashboardController;
use app\modules\v1\inventory\controllers\StockMovementsController;
use app\modules\v1\orders\controllers\CustomersController;
use app\modules\v1\orders\controllers\OrderLinesController;
use app\modules\v1\orders\controllers\OrdersController;
use app\modules\v1\users\controllers\MeController;
use app\modules\v1\users\controllers\UsersController;
use Override;
use yii\base\Module as YiiModule;

/**
 * The API's endpoints. Each feature keeps its code in a folder of its own (auth/, users/, catalog/, inventory/, orders/, dashboard/), and
 * its controllers are listed here: routes are `v1/<controller>/<action>` (config/routes.php).
 */
final class Module extends YiiModule
{
    /** @var array<string, class-string> */
    #[Override]
    public $controllerMap = [
        'auth' => AuthController::class,
        'me' => MeController::class,
        'users' => UsersController::class,
        'categories' => CategoriesController::class,
        'products' => ProductsController::class,
        'stock-movements' => StockMovementsController::class,
        'customers' => CustomersController::class,
        'orders' => OrdersController::class,
        'order-lines' => OrderLinesController::class,
        'dashboard' => DashboardController::class,
    ];
}
