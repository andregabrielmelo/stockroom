<?php

declare(strict_types=1);

namespace app\core\models;

use app\core\behaviors\AuditLogBehavior;
use app\core\behaviors\SoftDeleteBehavior;
use app\core\db\ActiveQuery;
use app\core\db\WorkspaceRecord;
use Override;

/**
 * One product of an order, and how many. Written only by OrderService: replaced as a whole while
 * the order is a draft, its price frozen when the order is confirmed.
 *
 * @property int $id
 * @property int $workspace_id
 * @property int $order_id
 * @property int $product_id
 * @property int $quantity
 * @property string $unit_price
 * @property-read Product|null $product
 */
final class OrderLine extends WorkspaceRecord
{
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
        unset($behaviors['timestamp'], $behaviors['blameable'], $behaviors[SoftDeleteBehavior::NAME], $behaviors[AuditLogBehavior::NAME]);

        return $behaviors;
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
}
