<?php

declare(strict_types=1);

namespace app\domain\inventory\models;

use app\core\behaviors\AuditLogBehavior;
use app\domain\workspaces\models\WorkspaceRecord;
use Override;
use yii\behaviors\TimestampBehavior;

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
        // The table has updated_at but no created_at.
        $behaviors['timestamp'] = [...(array) $behaviors['timestamp'], 'class' => TimestampBehavior::class, 'createdAtAttribute' => false];
        unset($behaviors['blameable'], $behaviors[AuditLogBehavior::NAME]);

        return $behaviors;
    }

    public function getAvailable(): int
    {
        return $this->on_hand - $this->reserved;
    }
}
