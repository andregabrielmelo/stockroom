<?php

declare(strict_types=1);

namespace app\modules\v1\inventory\requests;

use app\domain\inventory\models\StockMovement;
use yii\base\Model;

/**
 * Goods that arrived (POST /api/v1/stock-movements/receipts): how many of which product.
 */
final class ReceiptRequest extends Model
{
    public mixed $product_id = null;
    public mixed $quantity = null;
    public mixed $note = null;

    public function rules(): array
    {
        return [
            [['product_id', 'quantity'], 'required'],
            [['product_id'], 'integer'],
            [['quantity'], 'integer', 'min' => 1, 'max' => StockMovement::MAX_QUANTITY],
            [['note'], 'trim'],
            [['note'], 'string', 'max' => 255],
            [['note'], 'default', 'value' => null],
        ];
    }

    public function attributeLabels(): array
    {
        return StockMovement::instance()->attributeLabels();
    }
}
