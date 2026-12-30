<?php

declare(strict_types=1);

namespace app\modules\v1\orders\searches;

use app\core\base\SearchModel;
use app\core\db\ActiveQuery;
use app\domain\orders\Customer;
use app\domain\orders\Order;
use app\domain\orders\OrderStatus;
use Override;
use yii\data\ActiveDataProvider;

/**
 * The orders list: `q` is an order number or part of the customer's name; filters `status` and
 * `customer_id`. `?expand=customer,lines.product` loads them with the page.
 *
 * @extends SearchModel<Order>
 */
final class OrderSearch extends SearchModel
{
    public mixed $status = null;
    public mixed $customer_id = null;

    public function modelClass(): string
    {
        return Order::class;
    }

    public function rules(): array
    {
        return [
            ...parent::rules(),
            [['status'], 'in', 'range' => OrderStatus::values()],
            [['customer_id'], 'integer'],
        ];
    }

    #[Override]
    public function search(array $params): ActiveDataProvider
    {
        $dataProvider = parent::search($params);
        /** @var ActiveQuery<Order> $query */
        $query = $dataProvider->query;
        $orders = Order::tableName();
        $query->andFilterWhere(["$orders.status" => $this->status, "$orders.customer_id" => $this->customer_id]);
        if (is_string($this->q) && $this->q !== '') {
            $number = ltrim($this->q, '#');
            $query->joinWith('customer', false)->andWhere(['or',
                ['ilike', Customer::tableName() . '.name', $this->q],
                ctype_digit($number) && strlen($number) < 18 ? ["$orders.id" => (int) $number] : '0=1',
            ]);
        }

        return $dataProvider;
    }

    /**
     * None of the order's own: search() matches `q` itself.
     */
    protected function searchColumns(): array
    {
        return [];
    }
}
