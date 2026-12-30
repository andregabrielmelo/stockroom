<?php

declare(strict_types=1);

namespace app\modules\v1\orders\searches;

use app\core\exceptions\ValidationException;
use app\domain\orders\Customer;
use app\domain\orders\Order;
use app\domain\orders\OrderStatus;
use yii\base\Model;
use yii\data\ActiveDataProvider;

/**
 * The orders list: `q` is an order number or part of the customer's name; filters `status` and
 * `customer_id`. The customers (`?expand=customer`) are loaded with the page.
 */
final class OrderSearch extends Model
{
    public mixed $q = null;
    public mixed $status = null;
    public mixed $customer_id = null;

    public function rules(): array
    {
        return [
            [['q'], 'trim'],
            [['q'], 'string', 'max' => 200],
            [['status'], 'in', 'range' => OrderStatus::values()],
            [['customer_id'], 'integer'],
        ];
    }

    /**
     * @param array<array-key, mixed> $params the request's query parameters
     *
     * @throws ValidationException
     */
    public function search(array $params): ActiveDataProvider
    {
        $this->load($params, '');
        if (!$this->validate()) {
            throw new ValidationException($this->errors);
        }

        $orders = Order::tableName();
        $query = Order::find()->with('customer');
        $query->andFilterWhere(["$orders.status" => $this->status, "$orders.customer_id" => $this->customer_id]);
        if (is_string($this->q) && $this->q !== '') {
            $number = ltrim($this->q, '#');
            $query->joinWith('customer', false)->andWhere(['or',
                ['ilike', Customer::tableName() . '.name', $this->q],
                ctype_digit($number) && strlen($number) < 18 ? ["$orders.id" => (int) $number] : '0=1',
            ]);
        }

        return new ActiveDataProvider(['query' => $query]);
    }
}
