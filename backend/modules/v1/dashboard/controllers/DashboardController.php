<?php

declare(strict_types=1);

namespace app\modules\v1\dashboard\controllers;

use app\core\enums\OrderStatus;
use app\core\models\Order;
use app\core\models\Product;
use app\core\models\StockBalance;
use app\core\models\StockMovement;
use app\core\rest\Controller;
use Override;
use Yii;
use yii\db\Expression;
use yii\filters\AccessControl;
use yii\web\ForbiddenHttpException;

/**
 * GET /api/dashboard, behind dashboard:read: four numbers about the current workspace, each from
 * one query whatever the amount of data.
 *
 * - `products`: active products, and how many are under their minimum stock;
 * - `orders`: the number of orders in each status;
 * - `recent_movements`: the last stock movements, with their products and their stock (three
 *   queries).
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
                'denyCallback' => static fn(): never => throw new ForbiddenHttpException(Yii::t('app/error', 'You are not allowed to do this.')),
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
            'recent_movements' => array_values(array_map(
                static fn(StockMovement $movement): array => $movement->toArray([], ['product']),
                StockMovement::find()->with('product.balance')->orderBy([StockMovement::tableName() . '.id' => SORT_DESC])->limit(self::RECENT_MOVEMENTS)->all(),
            )),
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
     * @return array{total: int, low_stock: int}
     */
    private function products(): array
    {
        $products = Product::tableName();
        $balances = StockBalance::tableName();
        /** @var array{total: int|string, low_stock: int|string} $row */
        $row = Product::find()
            ->innerJoinWith('balance', false)
            ->andWhere(["$products.archived" => false])
            ->select([
                'total' => new Expression('count(*)'),
                'low_stock' => new Expression("count(*) FILTER (WHERE $balances.on_hand - $balances.reserved < $products.min_stock)"),
            ])
            ->asArray()
            ->one();

        return ['total' => (int) $row['total'], 'low_stock' => (int) $row['low_stock']];
    }

    /**
     * Every status, zero when no order has it.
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

        return array_map(
            static fn(string $value): int => (int) ($counts[$value] ?? 0),
            array_combine(OrderStatus::values(), OrderStatus::values()),
        );
    }
}
