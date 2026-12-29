<?php

declare(strict_types=1);

namespace app\core\models;

use app\core\behaviors\AuditLogBehavior;
use app\core\behaviors\SoftDeleteBehavior;
use app\core\db\WorkspaceRecord;
use Override;

/**
 * A product's stock: what is physically on hand, and how much of it confirmed orders have
 * reserved. Available to promise is the difference. Created with its product; StockService and
 * OrderService change it, inside the transaction that records why (ADR 022). Not audited: the
 * stock movements are its ledger.
 *
 * @property int $product_id
 * @property int $workspace_id
 * @property int $on_hand
 * @property int $reserved
 * @property string $updated_at
 * @property-read int $available
 */
final class StockBalance extends WorkspaceRecord
{
    public static function tableName(): string
    {
        return '{{%stock_balance}}';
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

    public function getAvailable(): int
    {
        return $this->on_hand - $this->reserved;
    }
}
