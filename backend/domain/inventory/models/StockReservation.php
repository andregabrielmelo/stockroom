<?php

declare(strict_types=1);

namespace app\domain\inventory\models;

use app\core\behaviors\AuditLogBehavior;
use app\domain\workspaces\models\WorkspaceRecord;
use Override;

/**
 * Units of a product a confirmed order holds (ADR 019): counted in the product's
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
        unset($behaviors['timestamp'], $behaviors['blameable'], $behaviors[AuditLogBehavior::NAME]);

        return $behaviors;
    }
}
