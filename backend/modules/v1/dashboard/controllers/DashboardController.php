<?php

declare(strict_types=1);

namespace app\modules\v1\dashboard\controllers;

use app\core\rest\Controller;
use app\domain\catalog\models\Product;
use app\domain\inventory\models\StockMovement;
use app\domain\orders\enums\OrderStatus;
use app\domain\orders\models\Order;
use Override;
use yii\db\Expression;
use yii\filters\AccessControl;

/**
 * GET /api/v1/dashboard, behind dashboard:read: a summary of the current workspace, in one request
 * whose number of queries doesn't grow with the data (DashboardTest checks it). Each block of the
 * response is one method:
 *
 * - `products`: active products, and how many of them are low on stock (two counts);
 * - `orders`: the number of orders in each status, 0 for a status no order has (one GROUP BY);
 * - `recent_movements`: the last stock movements, each with its product and the product's stock
 *   (three queries: the movements, then their products and balances, loaded together).
 *
 * The queries are scoped to the workspace by WorkspaceRecord::find(), like every domain query.
 */
final class DashboardController extends Controller
{
    public const int RECENT_MOVEMENTS = 8;

    /**
     * @return array<string, mixed>
     */
    #[Override]
    public function behaviors(): array
    {
        return [
            ...parent::behaviors(),
            'access' => [
                'class' => AccessControl::class,
                'rules' => [
                    ['allow' => true, 'actions' => ['options']],
                    ['allow' => true, 'actions' => ['view'], 'permissions' => ['dashboard:read']],
                ],
                'denyCallback' => self::denyAccess(...),
            ],
        ];
    }

    /**
     * @return array{products: array{total: int, low_stock: int}, orders: array<string, int>, recent_movements: list<array<mixed>>}
     */
    public function actionView(): array
    {
        return [
            'products' => $this->products(),
            'orders' => $this->ordersByStatus(),
            'recent_movements' => $this->recentMovements(),
        ];
    }

    /**
     * @return array<string, list<string>>
     */
    protected function verbs(): array
    {
        return ['view' => ['GET', 'HEAD']];
    }

    /**
     * Deleted products count in neither number. Low stock is ProductQuery::lowStock(), the rule the
     * products list filters on.
     *
     * @return array{total: int, low_stock: int}
     */
    private function products(): array
    {
        return [
            'total' => (int) Product::find()->notDeleted()->count(),
            'low_stock' => (int) Product::find()->notDeleted()->lowStock()->count(),
        ];
    }

    /**
     * Every status, in OrderStatus's order: the GROUP BY returns only the statuses some order has,
     * and the client shouldn't have to know the others are 0.
     *
     * @return array<string, int>
     */
    private function ordersByStatus(): array
    {
        $status = Order::tableName() . '.status';
        /** @var array<string, int|string> $counts */
        $counts = Order::find()
            ->select(['count' => new Expression('count(*)'), 'status' => $status])
            ->groupBy($status)
            ->indexBy('status')
            ->column();

        return [...array_fill_keys(OrderStatus::values(), 0), ...array_map(intval(...), $counts)];
    }

    /**
     * Newest first, each with its product's fields. Those include the stock (`on_hand`, `available`,
     * `low_stock`...), read from the product's balance, so products and balances are loaded with
     * the movements, one query each, instead of two queries per movement.
     *
     * @return list<array<mixed>>
     */
    private function recentMovements(): array
    {
        $movements = StockMovement::find()
            ->with('product.balance')
            ->orderBy([StockMovement::tableName() . '.id' => SORT_DESC])
            ->limit(self::RECENT_MOVEMENTS)
            ->all();

        return array_values(array_map(static fn(StockMovement $movement): array => $movement->toArray([], ['product']), $movements));
    }
}
