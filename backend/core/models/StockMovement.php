<?php

declare(strict_types=1);

namespace app\core\models;

use app\core\behaviors\AuditLogBehavior;
use app\core\behaviors\SoftDeleteBehavior;
use app\core\db\ActiveQuery;
use app\core\db\WorkspaceRecord;
use app\core\helpers\DateHelper;
use LogicException;
use Override;
use Yii;
use yii\behaviors\BlameableBehavior;
use yii\behaviors\TimestampBehavior;

/**
 * One line of the stock ledger: a signed change of a product's on-hand quantity, and why (ADR
 * 022). Written only by StockService, inside the transaction that changes the balance; never
 * updated or deleted. Not audited: it is the audit.
 *
 * @property int $id
 * @property int $workspace_id
 * @property int $product_id
 * @property string $type
 * @property int $quantity_delta
 * @property string|null $reference_type
 * @property int|null $reference_id
 * @property string|null $note
 * @property string|null $idempotency_key
 * @property string $created_at
 * @property int|null $created_by
 * @property-read Product|null $product
 */
final class StockMovement extends WorkspaceRecord
{
    /** The most one movement may add or remove. */
    public const int MAX_QUANTITY = 1_000_000;

    public static function tableName(): string
    {
        return '{{%stock_movement}}';
    }

    /**
     * @return array<int|string, mixed>
     */
    #[Override]
    public function behaviors(): array
    {
        $behaviors = parent::behaviors();
        unset($behaviors[SoftDeleteBehavior::NAME], $behaviors[AuditLogBehavior::NAME]);
        // Written once: created_at and created_by only.
        $behaviors['timestamp'] = [...(array) $behaviors['timestamp'], 'class' => TimestampBehavior::class, 'updatedAtAttribute' => false];
        $behaviors['blameable'] = ['class' => BlameableBehavior::class, 'updatedByAttribute' => false];

        return $behaviors;
    }

    /**
     * @param bool $insert
     */
    #[Override]
    public function beforeSave($insert): bool
    {
        if (!$insert) {
            throw new LogicException('Stock movements are never changed: record a new one.');
        }

        return parent::beforeSave($insert);
    }

    #[Override]
    public function beforeDelete(): bool
    {
        throw new LogicException('Stock movements are never deleted: record a new one.');
    }

    /**
     * Also the labels of the receipt and adjustment requests, which share these fields.
     *
     * @return array<string, string>
     */
    #[Override]
    public function attributeLabels(): array
    {
        return [
            'product_id' => Yii::t('app', 'Product'),
            'quantity' => Yii::t('app', 'Quantity'),
            'quantity_delta' => Yii::t('app', 'Change'),
            'note' => Yii::t('app', 'Note'),
        ];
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
        return [
            'id',
            'product_id',
            'type',
            'quantity_delta',
            'reference_type',
            'reference_id',
            'note',
            'created_at' => static fn(self $model): ?string => DateHelper::datetimeToIso8601($model->created_at),
            'created_by',
        ];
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
