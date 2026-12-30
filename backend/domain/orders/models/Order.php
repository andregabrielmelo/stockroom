<?php

declare(strict_types=1);

namespace app\domain\orders\models;

use app\core\exceptions\ValidationException;
use app\core\helpers\DateHelper;
use app\domain\catalog\models\Product;
use app\domain\catalog\queries\ProductQuery;
use app\domain\inventory\models\StockReservation;
use app\domain\orders\enums\OrderStatus;
use app\domain\orders\queries\CustomerQuery;
use app\domain\workspaces\models\WorkspaceRecord;
use Override;
use Yii;
use yii\db\ActiveQuery;
use yii\db\StaleObjectException;

/**
 * A customer's order (ADR 023, ADR 029). A draft is created and edited through the REST actions
 * (its customer here, its lines as OrderLine records); OrderService confirms, ships and cancels it.
 * Every save raises `version` (optimistic locking), and the rules refuse a status the order can't
 * move to, an edit of an order that isn't a draft, and a confirm without valid lines. Never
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
 * @property-read OrderStatus $orderStatus
 * @property-read Customer|null $customer
 * @property-read list<OrderLine> $lines
 * @property-read list<Product> $products
 * @property-read list<StockReservation> $reservations
 */
final class Order extends WorkspaceRecord
{
    /** A save that moves the status (OrderService); any other save is an edit. */
    public const string SCENARIO_TRANSITION = 'transition';

    /** The most lines one order may have. */
    public const int MAX_LINES = 50;

    public static function tableName(): string
    {
        return '{{%order}}';
    }

    public function optimisticLock(): string
    {
        return 'version';
    }

    /**
     * The same attributes in both: the scenario only tells validateStatus() a transition from an
     * edit. Status and total are validated, never loaded.
     *
     * @return array<string, list<string>>
     */
    #[Override]
    public function scenarios(): array
    {
        $attributes = ['customer_id', 'version', '!status', '!total'];

        return [self::SCENARIO_DEFAULT => $attributes, self::SCENARIO_TRANSITION => $attributes];
    }

    /**
     * @return list<array<int|string, mixed>>
     */
    #[Override]
    public function rules(): array
    {
        return [
            [['customer_id'], 'required'],
            [['customer_id'], 'integer'],
            // An order can keep a customer deleted later, but can't move to one.
            [
                ['customer_id'],
                'exist',
                'targetClass' => Customer::class,
                'targetAttribute' => 'id',
                'filter' => static fn(CustomerQuery $query): CustomerQuery => $query->notDeleted(),
                'when' => static fn(self $model): bool => $model->isAttributeChanged('customer_id', false),
                'message' => Yii::t('app/error', 'Choose a customer that exists and isn\'t deleted.'),
            ],
            [['version'], 'integer'],
            [['version'], 'default', 'value' => 0],
            // Not the client's to set: a new order is a draft with nothing to pay yet.
            [['!status'], 'default', 'value' => OrderStatus::Draft->value],
            [['!total'], 'default', 'value' => '0.00'],
            [['!status'], 'validateStatus'],
        ];
    }

    /**
     * @return array<string, string>
     */
    #[Override]
    public function attributeLabels(): array
    {
        return ['customer_id' => Yii::t('app', 'Customer')];
    }

    /**
     * In the transition scenario the status may move only where OrderStatus::reachableFrom()
     * allows; any other save (the customer, or the lines through linesChanged()) is an edit, a
     * draft staying a draft. Confirming also needs lines, each with a product that isn't deleted.
     */
    public function validateStatus(): void
    {
        if ($this->getIsNewRecord()) {
            return;
        }
        $from = OrderStatus::from((string) $this->getOldAttribute('status'));
        $to = $this->getScenario() === self::SCENARIO_TRANSITION ? $this->orderStatus : OrderStatus::Draft;
        if (!in_array($from, $to->reachableFrom(), true)) {
            $status = ['status' => $from->label()];
            $this->addError('status', match ($to) {
                OrderStatus::Draft => Yii::t('app/error', 'Only draft orders can be changed; this one is {status}.', $status),
                OrderStatus::Confirmed => Yii::t('app/error', 'Only draft orders can be confirmed; this one is {status}.', $status),
                OrderStatus::Shipped => Yii::t('app/error', 'Only confirmed orders can be shipped; this one is {status}.', $status),
                OrderStatus::Cancelled => Yii::t('app/error', 'Only draft and confirmed orders can be cancelled; this one is {status}.', $status),
            });

            return;
        }
        if ($to !== OrderStatus::Confirmed) {
            return;
        }
        $lines = (int) $this->getLines()->count();
        if ($lines === 0) {
            $this->addError('lines', Yii::t('app/error', 'Add at least one line before confirming the order.'));
        } elseif ((int) $this->getProducts()->notDeleted()->count() !== $lines) {
            $this->addError('lines', Yii::t('app/error', 'Every line needs a product that exists and isn\'t deleted.'));
        }
    }

    public function getOrderStatus(): OrderStatus
    {
        return OrderStatus::from($this->status);
    }

    /**
     * The sum of the lines, summed by PostgreSQL: numeric, so exact.
     */
    public function linesTotal(): string
    {
        $sum = $this->getLines()->sum('quantity * unit_price');

        return is_string($sum) ? $sum : '0.00';
    }

    /**
     * A line was added, changed or removed (OrderLine's afterSave() and afterDelete(), in the
     * line's transaction): the total follows, and the save raises the version and refuses an order
     * that isn't a draft.
     *
     * @throws ValidationException the order isn't a draft
     * @throws StaleObjectException the order changed since it was read
     */
    public function linesChanged(): void
    {
        $this->total = $this->linesTotal();
        // Always an UPDATE, so the version moves even when the total doesn't.
        $this->markAttributeDirty('updated_at');
        if (!$this->save()) {
            throw new ValidationException($this->getErrors());
        }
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
     * The lines' products, deleted ones included (`->notDeleted()` leaves them out).
     */
    public function getProducts(): ProductQuery
    {
        /** @var ProductQuery */
        return $this->hasMany(Product::class, ['id' => 'product_id'])->via('lines');
    }

    /**
     * What a confirmed order holds, in product order (the lock order).
     *
     * @return ActiveQuery<StockReservation>
     */
    public function getReservations(): ActiveQuery
    {
        /** @var ActiveQuery<StockReservation> */
        return $this->hasMany(StockReservation::class, ['order_id' => 'id'])->orderBy([StockReservation::tableName() . '.product_id' => SORT_ASC]);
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
