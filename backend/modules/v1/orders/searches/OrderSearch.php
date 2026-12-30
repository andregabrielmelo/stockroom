<?php

declare(strict_types=1);

namespace app\modules\v1\orders\searches;

use app\core\base\SearchModel;
use app\domain\orders\enums\OrderStatus;
use app\domain\orders\models\Customer;
use app\domain\orders\models\Order;
use Override;
use yii\db\ActiveQuery;

/**
 * The orders list: `q` is an order number or part of the customer's name; filters `status` and
 * `customer_id`. The customers (`?expand=customer`) are loaded with the page.
 *
 * @extends SearchModel<Order>
 */
final class OrderSearch extends SearchModel
{
    public mixed $status = null;
    public mixed $customer_id = null;

    public function rules(): array
    {
        return [
            ...parent::rules(),
            [['status'], 'in', 'range' => OrderStatus::values()],
            [['customer_id'], 'integer'],
        ];
    }

    #[Override]
    protected function query(): ActiveQuery
    {
        $orderTableName = Order::tableName();
        $customerTableName = Customer::tableName();
        $query = Order::find()->with('customer');
        $query->andFilterWhere(["$orderTableName.status" => $this->status, "$orderTableName.customer_id" => $this->customer_id]);
        if (is_string($this->q) && $this->q !== '') {
            $number = ltrim($this->q, '#');
            $query->joinWith('customer', false)->andWhere(['or',
                ['ilike', "$customerTableName.name", $this->q],
                ctype_digit($number) && strlen($number) < 18 ? ["$orderTableName.id" => (int) $number] : '0=1',
            ]);
        }

        return $query;
    }
}
