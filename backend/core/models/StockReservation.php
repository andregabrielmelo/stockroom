<?php

declare(strict_types=1);

namespace app\core\models;

use app\core\behaviors\AuditLogBehavior;
use app\core\behaviors\SoftDeleteBehavior;
use app\core\db\WorkspaceRecord;
use Override;

/**
 * Units of a product a confirmed order holds (ADR 022): counted in the product's
 * StockBalance::$reserved, released when the order ships or is cancelled. Written only by
 * OrderService.
 *
 * @property int $id
 * @property int $workspace_id
 * @property int $order_id
 * @property int $product_id
 * @property int $quantity
 * @property string $created_at
 */
final class StockReservation extends WorkspaceRecord
{
    public static function tableName(): string
    {
        return '{{%stock_reservation}}';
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
}
