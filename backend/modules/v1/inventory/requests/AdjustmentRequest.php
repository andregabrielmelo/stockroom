<?php

declare(strict_types=1);

namespace app\modules\v1\inventory\requests;

use app\domain\inventory\models\StockMovement;
use Yii;
use yii\base\Model;

/**
 * A correction after a count (POST /api/v1/stock-movements/adjustments): a signed change of one
 * product's stock, and why.
 */
final class AdjustmentRequest extends Model
{
    public mixed $product_id = null;
    public mixed $quantity_delta = null;
    public mixed $note = null;

    public function rules(): array
    {
        return [
            [['note'], 'trim'],
            [['product_id', 'quantity_delta', 'note'], 'required'],
            [['product_id'], 'integer'],
            [['quantity_delta'], 'integer', 'min' => -StockMovement::MAX_QUANTITY, 'max' => StockMovement::MAX_QUANTITY],
            [['quantity_delta'], 'compare', 'compareValue' => 0, 'operator' => '!=', 'type' => 'number', 'message' => Yii::t('app/error', 'An adjustment must change the stock.')],
            [['note'], 'string', 'max' => 255],
        ];
    }

    public function attributeLabels(): array
    {
        return StockMovement::instance()->attributeLabels();
    }
}
