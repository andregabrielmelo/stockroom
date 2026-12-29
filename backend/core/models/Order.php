<?php

declare(strict_types=1);

namespace app\core\models;

use app\core\behaviors\SoftDeleteBehavior;
use app\core\db\ActiveQuery;
use app\core\db\WorkspaceRecord;
use app\core\enums\OrderStatus;
use app\core\helpers\DateHelper;
use Override;

/**
 * A customer's order (ADR 023). OrderService writes it: a draft's customer and lines change
 * freely (optimistic locking on `version`), and confirm, ship and cancel move its status. Never
 * deleted: a draft that isn't wanted is cancelled.
 *
 * @property int $id
 * @property int $workspace_id
 * @property int $customer_id
 * @property string $status
 * @property string $total
 * @property string|null $confirmed_at
 * @property string|null $shipped_at
 * @property string|null $cancelled_at
 * @property int $version
 * @property string $created_at
 * @property string $updated_at
 * @property int|null $created_by
 * @property int|null $updated_by
 * @property-read Customer|null $customer
 * @property-read list<OrderLine> $lines
 */
final class Order extends WorkspaceRecord
{
    public static function tableName(): string
    {
        return '{{%order}}';
    }

    /**
     * @return array<int|string, mixed>
     */
    #[Override]
    public function behaviors(): array
    {
        $behaviors = parent::behaviors();
        unset($behaviors[SoftDeleteBehavior::NAME]);

        return $behaviors;
    }

    public function optimisticLock(): string
    {
        return 'version';
    }

    /**
     * Orders with everything their page shows: the customer, and the lines with their products
     * and the products' stock, in four queries whatever the number of lines.
     *
     * @return ActiveQuery<self>
     */
    public static function findWithLines(): ActiveQuery
    {
        return self::find()->with(['customer', 'lines.product.balance']);
    }

    public function orderStatus(): OrderStatus
    {
        return OrderStatus::from($this->status);
    }

    /**
     * @return ActiveQuery<Customer>
     */
    public function getCustomer(): ActiveQuery
    {
        /** @var ActiveQuery<Customer> */
        return $this->hasOne(Customer::class, ['id' => 'customer_id']);
    }

    /**
     * In product order: the order OrderService locks their balances in.
     *
     * @return ActiveQuery<OrderLine>
     */
    public function getLines(): ActiveQuery
    {
        /** @var ActiveQuery<OrderLine> */
        return $this->hasMany(OrderLine::class, ['order_id' => 'id'])->orderBy([OrderLine::tableName() . '.product_id' => SORT_ASC]);
    }

    /**
     * @return array<int|string, string|callable>
     */
    #[Override]
    public function fields(): array
    {
        return [
            'id',
            'customer_id',
            'status',
            'total',
            'confirmed_at' => static fn(self $model): ?string => DateHelper::datetimeToIso8601($model->confirmed_at),
            'shipped_at' => static fn(self $model): ?string => DateHelper::datetimeToIso8601($model->shipped_at),
            'cancelled_at' => static fn(self $model): ?string => DateHelper::datetimeToIso8601($model->cancelled_at),
            'version',
            'created_at' => static fn(self $model): ?string => DateHelper::datetimeToIso8601($model->created_at),
            'updated_at' => static fn(self $model): ?string => DateHelper::datetimeToIso8601($model->updated_at),
        ];
    }

    /**
     * @return list<string>
     */
    #[Override]
    public function extraFields(): array
    {
        return ['customer', 'lines'];
    }
}
