<?php

declare(strict_types=1);

namespace app\domain\orders\models;

use app\core\behaviors\AuditLogBehavior;
use app\core\exceptions\ValidationException;
use app\domain\catalog\models\Product;
use app\domain\catalog\queries\ProductQuery;
use app\domain\inventory\models\StockMovement;
use app\domain\workspaces\models\WorkspaceRecord;
use LogicException;
use Override;
use Yii;
use yii\db\ActiveQuery;
use yii\db\StaleObjectException;

/**
 * One product of an order, and how many (ADR 020). Added, changed and removed while the order is
 * a draft (/api/v1/orders/{id}/lines), at the product's current price; OrderService freezes the
 * price when the order is confirmed. Each write updates the order in the same transaction (its
 * total and version), which refuses an order that isn't a draft.
 *
 * @property int $id
 * @property int $workspace_id
 * @property int $order_id
 * @property int $product_id
 * @property int $quantity
 * @property string $unit_price
 * @property-read Order|null $order
 * @property-read Product|null $product
 */
final class OrderLine extends WorkspaceRecord
{
    public const string SCENARIO_UPDATE = 'update';

    public static function tableName(): string
    {
        return '{{%order_line}}';
    }

    /**
     * @return array<int|string, mixed>
     */
    #[Override]
    public function behaviors(): array
    {
        $behaviors = parent::behaviors();
        unset($behaviors['timestamp'], $behaviors['blameable'], $behaviors[AuditLogBehavior::NAME]);

        return $behaviors;
    }

    /**
     * A line's product is chosen once; afterwards only its quantity changes.
     *
     * @return array<string, list<string>>
     */
    #[Override]
    public function scenarios(): array
    {
        return [
            self::SCENARIO_DEFAULT => ['product_id', 'quantity'],
            self::SCENARIO_UPDATE => ['quantity'],
        ];
    }

    /**
     * The line and its order's update in one transaction.
     *
     * @return array<string, int>
     */
    #[Override]
    public function transactions(): array
    {
        return [self::SCENARIO_DEFAULT => self::OP_ALL, self::SCENARIO_UPDATE => self::OP_ALL];
    }

    /**
     * @return list<array<int|string, mixed>>
     */
    #[Override]
    public function rules(): array
    {
        return [
            [['product_id', 'quantity'], 'required'],
            [['product_id'], 'integer'],
            [
                ['product_id'],
                'exist',
                'targetClass' => Product::class,
                'targetAttribute' => 'id',
                'filter' => static fn(ProductQuery $query): ProductQuery => $query->notDeleted(),
                'message' => Yii::t('app/error', 'Every line needs a product that exists and isn\'t deleted.'),
            ],
            [['product_id'], 'unique', 'targetAttribute' => ['order_id', 'product_id'], 'message' => Yii::t('app/error', 'Each product goes on one line only.')],
            [['product_id'], 'validateLineCount'],
            [['quantity'], 'integer', 'min' => 1, 'max' => StockMovement::MAX_QUANTITY],
        ];
    }

    public function validateLineCount(): void
    {
        if ($this->getIsNewRecord() && (int) OrderLine::find()->andWhere([self::tableName() . '.order_id' => $this->order_id])->count() >= Order::MAX_LINES) {
            $this->addError('product_id', Yii::t('app/error', 'An order has at most {max} lines.', ['max' => Order::MAX_LINES]));
        }
    }

    /**
     * @return ActiveQuery<Order>
     */
    public function getOrder(): ActiveQuery
    {
        /** @var ActiveQuery<Order> */
        return $this->hasOne(Order::class, ['id' => 'order_id']);
    }

    /**
     * @return ActiveQuery<Product>
     */
    public function getProduct(): ActiveQuery
    {
        /** @var ActiveQuery<Product> */
        return $this->hasOne(Product::class, ['id' => 'product_id']);
    }

    /**
     * A draft's line costs what its product costs now.
     *
     * @param bool $insert
     */
    #[Override]
    public function beforeSave($insert): bool
    {
        $this->unit_price = ($this->product ?? throw new LogicException("Line $this->id has no product."))->unit_price;

        return parent::beforeSave($insert);
    }

    /**
     * @param bool $insert
     * @param array<string, mixed> $changedAttributes
     *
     * @throws ValidationException the order isn't a draft
     * @throws StaleObjectException the order changed since it was read
     */
    #[Override]
    public function afterSave($insert, $changedAttributes): void
    {
        parent::afterSave($insert, $changedAttributes);
        $this->requireOrder()->linesChanged();
    }

    /**
     * @throws ValidationException the order isn't a draft
     * @throws StaleObjectException the order changed since it was read
     */
    #[Override]
    public function afterDelete(): void
    {
        parent::afterDelete();
        $this->requireOrder()->linesChanged();
    }

    /**
     * @return array<int|string, string|callable>
     */
    #[Override]
    public function fields(): array
    {
        return ['id', 'product_id', 'quantity', 'unit_price'];
    }

    /**
     * @return list<string>
     */
    #[Override]
    public function extraFields(): array
    {
        return ['product'];
    }

    private function requireOrder(): Order
    {
        return $this->order ?? throw new LogicException("Line $this->id has no order.");
    }
}
